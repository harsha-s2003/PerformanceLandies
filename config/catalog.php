<?php

return [

    /*
    | Pictures are never downloaded from addresses inside the local network,
    | except from these hosts. Separate several with commas.
    */
    'trusted_image_hosts' => array_filter(explode(',', (string) env(
        'PRODUCT_IMAGE_TRUSTED_HOSTS',
        env('APP_ENV') === 'local' ? 'localhost,127.0.0.1' : '',
    ))),

    /*
    | A copy of WordPress's wp-content/uploads can be put here (on the
    | "local" disk). Imports look here before downloading a picture.
    */
    'image_folder' => 'import-images',

];
