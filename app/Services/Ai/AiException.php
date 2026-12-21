<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * A failure we can show to users as-is (refusal, truncated output, bad artwork...).
 */
class AiException extends RuntimeException {}
