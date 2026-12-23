<?php

namespace App\Services\HHA;

use RuntimeException;

/**
 * Thrown when a Phase 1 scenario is refused before anything is sent to HHAeXchange
 * (no dummy data selected, real data without --allow-real-data, incomplete row).
 */
class HHAPhase1RefusedException extends RuntimeException {}
