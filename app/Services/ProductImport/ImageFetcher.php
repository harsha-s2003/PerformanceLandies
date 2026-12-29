<?php

namespace App\Services\ProductImport;

use App\Models\ProductMultiimage;
use App\Services\ProductSaver;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Gets the file for an imported image that is only a link so far.
 *
 * Links come from an uploaded file, so they are not trusted: addresses in
 * the local network are refused (see config/catalog.php) and only real
 * pictures are kept.
 */
class ImageFetcher
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const MAX_BYTES = 10 * 1024 * 1024;

    private const MAX_REDIRECTS = 3;

    /** After this many failed connections a site is not tried again. */
    private const GIVE_UP_AFTER = 3;

    /** @var array<string, int> host => failed connections in a row */
    private array $unreachable = [];

    /**
     * What is wrong with a link or file name, without fetching it.
     */
    public static function problemWith(string $link): ?string
    {
        $isLink = str_contains($link, '://');
        $path = $isLink ? (string) parse_url($link, PHP_URL_PATH) : $link;
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $short = mb_strimwidth($link, 0, 120, '…');

        return match (true) {
            strlen($link) > 2000 => __('a link is too long.'),
            $isLink && (! in_array(strtolower((string) parse_url($link, PHP_URL_SCHEME)), ['http', 'https'], true) || ! parse_url($link, PHP_URL_HOST)) => __('":link" is not a web link.', ['link' => $short]),
            ($isLink && $extension !== '' || ! $isLink) && ! in_array($extension, self::EXTENSIONS, true) => __('":link" is not a picture. Use :types.', ['link' => $short, 'types' => implode(', ', self::EXTENSIONS)]),
            ! $isLink && self::localFile($link) === null => __('there is no file ":link" in the :folder folder.', ['link' => $short, 'folder' => config('catalog.image_folder')]),
            default => null,
        };
    }

    /**
     * @return string|null why it failed, or null when the image has its file
     */
    public function fetch(ProductMultiimage $image): ?string
    {
        try {
            $contents = $this->contents($image);
            $type = strlen($contents) <= self::MAX_BYTES ? (@getimagesizefromstring($contents)['mime'] ?? '') : '';
            $extension = self::TYPES[$type] ?? throw new RuntimeException(__('This is not a picture, or it is larger than 10 MB.'));

            $path = 'products/'.Str::random(40).'.'.$extension;

            if (! $this->disk()->put($path, $contents)) {
                throw new RuntimeException(__('The picture could not be stored.'));
            }

            try {
                $image->update(['image_path' => $path]);
            } catch (Throwable $e) {
                $this->disk()->delete($path);

                throw $e;
            }

            return null;
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    }

    private function contents(ProductMultiimage $image): string
    {
        $link = (string) $image->original_url;

        // Many products share a picture: get it once, then copy it.
        $path = ProductMultiimage::where('original_url', $link)->whereNotNull('image_path')->value('image_path');

        // A link to a picture of this very store.
        if (! $path && str_starts_with($link, asset('storage/products').'/')) {
            $path = 'products/'.basename(rawurldecode((string) parse_url($link, PHP_URL_PATH)));
        }

        if ($path && $this->disk()->exists($path)) {
            return (string) $this->disk()->get($path);
        }

        [$disk, $file] = self::localFile($link) ?? [null, null];

        return $disk ? (string) $disk->get($file) : $this->download($link);
    }

    /**
     * Find a link or file name in the import folder, which may be a copy of
     * WordPress's uploads folder, or among the store's own pictures.
     *
     * @return array{0: Filesystem, 1: string}|null
     */
    private static function localFile(string $link): ?array
    {
        $path = str_contains($link, '://') ? rawurldecode((string) parse_url($link, PHP_URL_PATH)) : $link;
        $path = ltrim(str_replace('\\', '/', $path), '/');

        if (in_array('..', explode('/', $path), true) || str_contains($path, ':')) {
            return null;
        }

        $folder = config('catalog.image_folder');
        $local = Storage::disk('local');

        foreach (array_unique([Str::after($path, 'wp-content/uploads/'), $path, basename($path)]) as $candidate) {
            if ($candidate !== '' && $local->exists("{$folder}/{$candidate}")) {
                return [$local, "{$folder}/{$candidate}"];
            }
        }

        $public = Storage::disk(ProductSaver::DISK);

        return ! str_contains($link, '://') && str_starts_with($path, 'products/') && $public->exists($path) ? [$public, $path] : null;
    }

    private function download(string $link): string
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            // Spaces and letters like é must be encoded in a request.
            $url = (string) preg_replace_callback('/[^\x21-\x7E]/', fn (array $m) => rawurlencode($m[0]), $link);
            $host = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));

            if (($this->unreachable[$host] ?? 0) >= self::GIVE_UP_AFTER) {
                throw new RuntimeException(__('The site :host cannot be reached.', ['host' => $host]));
            }

            try {
                $response = Http::timeout(15)->connectTimeout(4)->withOptions([
                    'allow_redirects' => false,
                    'curl' => $this->pinnedAddress($url, $host),
                    'progress' => function ($total, $received) {
                        if (max($total, $received) > self::MAX_BYTES) {
                            throw new RuntimeException(__('The picture is larger than 10 MB.'));
                        }
                    },
                ])->get($url);
            } catch (ConnectionException) {
                $this->unreachable[$host] = ($this->unreachable[$host] ?? 0) + 1;

                throw new RuntimeException(__('The site :host cannot be reached.', ['host' => $host]));
            }

            unset($this->unreachable[$host]);

            if (! $response->redirect()) {
                return $response->successful()
                    ? $response->body()
                    : throw new RuntimeException(__('The site :host answered with error :status.', ['host' => $host, 'status' => $response->status()]));
            }

            $next = $response->header('Location');

            if (! preg_match('#^https?://#i', $next)) {
                throw new RuntimeException(__('The link leads to another address that cannot be used.'));
            }

            $link = $next;
        }

        throw new RuntimeException(__('The link is forwarded too many times.'));
    }

    /**
     * Refuse addresses inside the network, and make curl use the address
     * that was checked instead of looking the name up a second time.
     *
     * @return array<int, array<int, string>>
     */
    private function pinnedAddress(string $url, string $host): array
    {
        if (in_array($host, config('catalog.trusted_image_hosts'), true)) {
            return [];
        }

        $addresses = gethostbynamel($host) ?: throw new RuntimeException(__('The site :host was not found.', ['host' => $host]));

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new RuntimeException(__('Pictures cannot be downloaded from :host: it is an address inside a private network.', ['host' => $host]));
            }
        }

        $port = parse_url($url, PHP_URL_PORT) ?? (str_starts_with(strtolower($url), 'https') ? 443 : 80);

        return [CURLOPT_RESOLVE => ["{$host}:{$port}:{$addresses[0]}"]];
    }

    private function disk(): Filesystem
    {
        return Storage::disk(ProductSaver::DISK);
    }
}
