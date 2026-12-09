<?php

namespace phpmock\environment;

use phpmock\TestCaseTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests SleepEnvironmentBuilder.
 *
 * @author Markus Malkusch <markus@malkusch.de>
 * @link bitcoin:1335STSwu9hST4vcMRppEPgENMHD2r1REK Donations
 * @license http://www.wtfpl.net/txt/copying/ WTFPL
 * @see SleepEnvironmentBuilder
 */
class SleepEnvironmentBuilderTest extends TestCase
{
    use TestCaseTrait;

    /**
     * @var MockEnvironment The build environment.
     */
    private $environment;

    protected function setUpCompat()
    {
        $builder = new SleepEnvironmentBuilder();
        $builder->addNamespace(__NAMESPACE__)
                ->setTimestamp(1234);

        $this->environment = $builder->build();
        $this->environment->enable();
    }

    protected function tearDownCompat()
    {
        $this->environment->disable();
    }

    /**
     * Tests mocking functions accross several namespaces.
     */
    public function testAddNamespace()
    {
        $builder = new SleepEnvironmentBuilder();
        $builder->addNamespace(__NAMESPACE__)
                ->addNamespace("testAddNamespace")
                ->setTimestamp(1234);

        $this->environment->disable();
        $this->environment = $builder->build();
        $this->environment->enable();

        $time = time();
        \testAddNamespace\sleep(123);
        sleep(123);

        $this->assertEquals(2 * 123 + $time, time());
        $this->assertEquals(2 * 123 + $time, \testAddNamespace\time());
    }

    /**
     * Tests sleep()
     */
    public function testSleep()
    {
        $time = time();
        $microtime = microtime(true);
        sleep(1);

        $this->assertEquals($time + 1, time());
        $this->assertEquals($microtime + 1, microtime(true));
        $this->assertEquals($time + 1, date("U"));
    }

    /**
     * Tests usleep()
     *
     * @param int $microseconds Microseconds.
     * @dataProvider provideTestUsleep
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTestUsleep')]
    public function testUsleep($microseconds)
    {
        $time = time();
        $microtime = microtime(true);
        usleep($microseconds);

        $delta = $microseconds / 1000000;
        $this->assertEquals((int)($time + $delta), time());
        $this->assertEquals((int)($time + $delta), date("U"));
        $this->assertEquals($microtime + $delta, microtime(true));
    }

    /**
     * Returns test cases for testUsleep().
     *
     * @return int[][] Test cases.
     */
    public static function provideTestUsleep()
    {
        return [
            [1000],
            [999999],
            [1000000],
        ];
    }

    /**
     * Tests date()
     */
    public function testDate()
    {
        $time = time();
        sleep(100);

        $this->assertEquals($time + 100, date("U"));
    }

    /**
     * Tests hrtime()
     */
    public function testHrtime()
    {
        $this->skipIfHrtimeIsNotMocked();

        // The time starts at zero, it doesn't depend on the timestamp.
        $this->assertSame([0, 0], hrtime());
        $this->assertSame([0, 0], hrtime(false));
        $this->assertSame($this->getNumber(0, 0), hrtime(true));

        sleep(10);
        usleep(1);

        $this->assertSame([10, 1000], hrtime());
        $this->assertSame([10, 1000], hrtime(false));
        $this->assertSame($this->getNumber(10, 1000), hrtime(true));
    }

    /**
     * Tests that usleep() increases hrtime() by exact microseconds.
     *
     * @param int $microseconds Microseconds.
     * @dataProvider provideTestUsleep
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTestUsleep')]
    public function testUsleepIncreasesHrtime($microseconds)
    {
        $this->skipIfHrtimeIsNotMocked();

        sleep(1000000000);
        usleep($microseconds);
        usleep(1);

        $this->assertSame(
            [1000000000 + (int) (($microseconds + 1) / 1000000), ($microseconds + 1) % 1000000 * 1000],
            hrtime()
        );
    }

    /**
     * Tests mocking hrtime() across several namespaces.
     */
    public function testHrtimeInSeveralNamespaces()
    {
        $this->skipIfHrtimeIsNotMocked();

        $builder = new SleepEnvironmentBuilder();
        $builder->addNamespace(__NAMESPACE__)
                ->addNamespace("testHrtimeInSeveralNamespaces");

        $this->environment->disable();
        $this->environment = $builder->build();
        $this->environment->enable();

        \testHrtimeInSeveralNamespaces\sleep(123);
        usleep(123);

        $this->assertSame([123, 123000], hrtime());
        $this->assertSame([123, 123000], \testHrtimeInSeveralNamespaces\hrtime());
    }

    /**
     * Tests that the environment doesn't define hrtime() before PHP 8.0.
     */
    public function testHrtimeIsNotMockedBeforePhp8()
    {
        if (PHP_VERSION_ID >= 80000) {
            $this->markTestSkipped("The environment mocks hrtime() on PHP 8.0 and newer.");
        }

        $this->assertFalse(function_exists(__NAMESPACE__ . "\\hrtime"));
    }

    /**
     * Skips the test if the environment doesn't mock hrtime().
     */
    private function skipIfHrtimeIsNotMocked()
    {
        if (PHP_VERSION_ID < 80000) {
            $this->markTestSkipped("The environment mocks hrtime() on PHP 8.0 and newer only.");
        }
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
