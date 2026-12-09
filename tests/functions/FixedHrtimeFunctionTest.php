<?php

namespace phpmock\functions;

use phpmock\MockBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Tests FixedHrtimeFunction.
 *
 * @license http://www.wtfpl.net/txt/copying/ WTFPL
 * @see FixedHrtimeFunction
 */
class FixedHrtimeFunctionTest extends TestCase
{
    /**
     * Tests getHrtime().
     */
    public function testGetHrtime()
    {
        $function = new FixedHrtimeFunction();
        $this->assertSame([0, 0], $function->getHrtime());
        $this->assertSame([0, 0], $function->getHrtime(false));
        $this->assertSame($this->getNumber(0, 0), $function->getHrtime(true));

        $function->increment(1.5);
        $this->assertSame([1, 500000000], $function->getHrtime());
        $this->assertSame([1, 500000000], $function->getHrtime(false));
        $this->assertSame($this->getNumber(1, 500000000), $function->getHrtime(true));
    }

    /**
     * Tests getCallable()
     */
    public function testGetCallable()
    {
        if (PHP_VERSION_ID >= 70300 && PHP_VERSION_ID < 80000) {
            $this->markTestSkipped("A mocked hrtime() needs an argument on PHP 7.3 and 7.4.");
        }

        $function = new FixedHrtimeFunction();
        $function->increment(1.5);

        $builder = new MockBuilder();
        $builder->setNamespace(__NAMESPACE__)
                ->setName("hrtime")
                ->setFunctionProvider($function);

        $mock = $builder->build();
        $mock->enable();
        $this->assertSame([1, 500000000], hrtime());
        $this->assertSame([1, 500000000], hrtime(false));
        $this->assertSame($this->getNumber(1, 500000000), hrtime(true));

        $mock->disable();
    }

    /**
     * Tests that getHrtime() returns the same types as the built-in hrtime().
     */
    public function testGetHrtimeReturnsTheTypesOfHrtime()
    {
        if (PHP_VERSION_ID < 70300) {
            $this->markTestSkipped("hrtime() needs PHP 7.3.");
        }

        $function = new FixedHrtimeFunction();
        $function->increment(1.5);

        $this->assertSame(
            array_map('gettype', \hrtime()),
            array_map('gettype', $function->getHrtime())
        );
        $this->assertSame(
            array_map('gettype', \hrtime(false)),
            array_map('gettype', $function->getHrtime(false))
        );
        $this->assertSame(gettype(\hrtime(true)), gettype($function->getHrtime(true)));
    }

    /**
     * Tests increment().
     *
     * @param int[] $expected   The expected seconds and nanoseconds.
     * @param array $increments The amounts of increase in seconds.
     * @dataProvider provideTestIncrement
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTestIncrement')]
    public function testIncrement(array $expected, array $increments)
    {
        $function = new FixedHrtimeFunction();
        foreach ($increments as $increment) {
            $function->increment($increment);
        }

        $this->assertSame($expected, $function->getHrtime());
        $this->assertSame($this->getNumber($expected[0], $expected[1]), $function->getHrtime(true));
    }

    /**
     * Returns test cases for testIncrement().
     *
     * @return array Test cases.
     */
    public static function provideTestIncrement()
    {
        // That's how UsleepFunction converts one microsecond into seconds.
        $microsecond = 1 / 1000000;

        return [
            [[0, 0], [0]],
            [[1, 0], [1]],
            [[3, 0], [1, 2]],
            [[0, 1000], [$microsecond]],
            [[0, 65000], [65 / 1000000]],
            [[0, 999999000], [999999 / 1000000]],
            [[1, 0], [999999 / 1000000, $microsecond]],
            [[1, 500000000], [1500000 / 1000000]],
            [[2, 0], [0.5, 0.5, 0.5, 0.5]],
            [[1000000000, 1000], [1000000000, $microsecond]],
            [[1000000000, 2000], [$microsecond, 1000000000, $microsecond]],
            [[86405, 0], [3, $microsecond, 86400, 999999 / 1000000, $microsecond, 999999 / 1000000]],
            [[0, 1], [0.000000001]],
            [[0, 500000000], [1, -0.5]],
        ];
    }

    /**
     * Tests that many small increments don't accumulate a rounding error.
     */
    public function testIncrementIsExactForMicroseconds()
    {
        $function = new FixedHrtimeFunction();
        $function->increment(1000000000);
        for ($i = 0; $i < 1000000; $i++) {
            $function->increment(1 / 1000000);
        }

        $this->assertSame([1000000001, 0], $function->getHrtime());
    }

    /**
     * Returns the nanoseconds as hrtime(true) returns them.
     *
     * @param int $seconds     The seconds.
     * @param int $nanoseconds The nanoseconds since the last full second.
     *
     * @return int|float The nanoseconds, a float on 32-bit platforms.
     */
    private function getNumber($seconds, $nanoseconds)
    {
        $number = $seconds * 1000000000 + $nanoseconds;

        return PHP_INT_SIZE < 8 ? (float) $number : $number;
    }
}
