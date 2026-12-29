<?php

namespace App\Services\ProductImport;

use RuntimeException;

/**
 * The file as a whole cannot be used. The message is shown to the admin.
 */
class InvalidProductFile extends RuntimeException {}
