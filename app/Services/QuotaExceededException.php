<?php

namespace App\Services;

use RuntimeException;

/** الحد اليومي لمفتاح Gemini خلص (مش ضغط مؤقت) */
class QuotaExceededException extends RuntimeException {}
