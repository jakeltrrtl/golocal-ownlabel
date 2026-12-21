<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns a stream of 0-1 progress fractions into occasional percentage writes, so a
 * progress bar can follow the AI without a database write for every streamed chunk.
 * Progress never goes backwards, and a failed write never stops the work it reports.
 */
final class ThrottledProgress
{
    /**
     * @param  Closure(int): mixed  $write  stores the new percentage
     * @return Closure(float): void
     */
    public static function make(Closure $write, float $everySeconds = 1.0): Closure
    {
        $last = -1;
        $lastAt = 0.0;

        return function (float $fraction) use ($write, $everySeconds, &$last, &$lastAt): void {
            $percent = (int) floor(max(0.0, min(1.0, $fraction)) * 100);
            $now = microtime(true);

            if ($percent <= $last || ($now - $lastAt < $everySeconds && $percent - $last < 10)) {
                return;
            }

            $last = $percent;
            $lastAt = $now;

            try {
                $write($percent);
            } catch (Throwable $e) {
                Log::debug('Could not save AI progress', ['exception' => $e->getMessage()]);
            }
        };
    }
}
