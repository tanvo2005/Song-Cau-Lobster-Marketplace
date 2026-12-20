<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use RuntimeException;

final class ServiceTemporarilyUnavailableException extends RuntimeException {}
