<?php

namespace phpmock\functions;

/**
 * Mock function for hrtime() which returns always the same time.
 *
 * The time starts at zero and is not related to the mocked time() or
 * microtime(), as the origin of PHP's hrtime() is arbitrary as well.
 * The time is kept in integers, so incrementing it by whole microseconds
 * doesn't accumulate rounding errors.
 *
 * @license http://www.wtfpl.net/txt/copying/ WTFPL
 */
class FixedHrtimeFunction implements FunctionProvider, Incrementable
{
    /**
     * @var int The nanoseconds of one second.
     */
    const NANOSECONDS_PER_SECOND = 1000000000;

    /**
     * @var int The seconds.
     */
    private $seconds = 0;

    /**
     * @var int The nanoseconds since the last full second.
     */
    private $nanoseconds = 0;

    /**
     * Returns this object as a callable for the mock function.
     *
     * @return callable The callable for this object.
     */
    public function getCallable()
    {
        return [$this, "getHrtime"];
    }

    /**
     * Returns the time.
     *
     * @param bool $as_number If true returns the nanoseconds, else an array
     *                        of the seconds and the nanoseconds.
     * @return mixed The time. The nanoseconds are an int, or a float on
     *               32-bit platforms.
     * @SuppressWarnings(PHPMD)
     */
    public function getHrtime($as_number = false)
    {
        if (!$as_number) {
            return [$this->seconds, $this->nanoseconds];
        }

        $number = $this->seconds * self::NANOSECONDS_PER_SECOND + $this->nanoseconds;

        // On 32-bit platforms hrtime(true) returns always a float.
        return PHP_INT_SIZE < 8 ? (float) $number : $number;
    }

    public function increment($increment)
    {
        // Converts the amount into a number, as the other Incrementables do.
        $increment += 0;
        if (is_int($increment)) {
            $this->seconds += $increment;
            return;
        }

        $seconds     = (int) floor($increment);
        $nanoseconds = (int) round(($increment - $seconds) * self::NANOSECONDS_PER_SECOND);

        $this->seconds     += $seconds;
        $this->nanoseconds += $nanoseconds;

        if ($this->nanoseconds >= self::NANOSECONDS_PER_SECOND) {
            $this->seconds++;
            $this->nanoseconds -= self::NANOSECONDS_PER_SECOND;
        }
    }
}
