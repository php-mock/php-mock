<?php

namespace phpmock;

use phpmock\generator\MockFunctionGenerator;

/**
 * Tests Mock.
 *
 * @author Markus Malkusch <markus@malkusch.de>
 * @link bitcoin:1335STSwu9hST4vcMRppEPgENMHD2r1REK Donations
 * @license http://www.wtfpl.net/txt/copying/ WTFPL
 * @see Mock
 */
class MockTest extends AbstractMockTestCase
{
    protected function defineFunction($namespace, $functionName)
    {
        $mock = new Mock($namespace, $functionName, function () {
        });
        $mock->define();
    }

    protected function mockFunction($namespace, $functionName, callable $function)
    {
        $mock = new Mock($namespace, $functionName, $function);
        $mock->enable();
    }

    protected function disableMocks()
    {
        Mock::disableAll();
    }

    /**
     * Tests enable().
     */
    public function testEnable()
    {
        $mock = new Mock(
            __NAMESPACE__,
            "rand",
            function () {
                return 1234;
            }
        );
        $this->assertNotEquals(1234, rand());
        $mock->enable();
        $this->assertEquals(1234, rand());
    }

    /**
     * Tests disabling and enabling again.
     */
    public function testReenable()
    {
        $mock = new Mock(
            __NAMESPACE__,
            "time",
            function () {
                return 1234;
            }
        );
        $mock->enable();
        $mock->disable();
        $mock->enable();
        $this->assertEquals(1234, time());
    }

    /**
     * Tests disableAll().
     */
    public function testDisableAll()
    {
        $mock2 = new Mock(__NAMESPACE__, "min", "max");
        $mock2->enable();

        Mock::disableAll();

        $this->assertNotEquals(1234, time());
        $this->assertEquals(1, min([1, 2]));
    }

    /**
     * Tests that an argument with the value of DEFAULT_ARGUMENT is passed.
     *
     * @param string $functionName The mocked function.
     * @param array  $arguments    The arguments of the call.
     * @dataProvider provideTestDefaultArgumentAsValue
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTestDefaultArgumentAsValue')]
    public function testDefaultArgumentAsValue($functionName, array $arguments)
    {
        $this->mockFunction(__NAMESPACE__, $functionName, function () {
            return func_get_args();
        });

        $result = call_user_func_array(__NAMESPACE__ . "\\$functionName", $arguments);
        $this->assertSame($arguments, $result);
    }

    /**
     * Returns test cases for testDefaultArgumentAsValue().
     *
     * @return array Test cases.
     */
    public static function provideTestDefaultArgumentAsValue()
    {
        $value = MockFunctionGenerator::DEFAULT_ARGUMENT;

        $cases = [
            "required parameter"               => ["strrev", [$value]],
            "required parameter before others" => ["str_repeat", [$value, 2]],
            "variadic parameter"               => ["sprintf", ["%s%s", $value, "foo"]],
            "undefined function"               => ["testDefaultArgumentAsValue", [$value, "foo"]],
        ];
        if (PHP_VERSION_ID < 80600) {
            // Since PHP 8.6 a partial application passes the same arguments.
            $cases["last passed optional parameter"] = ["rtrim", ["foo", $value]];
        }

        return $cases;
    }

    /**
     * Tests that an argument with the value of DEFAULT_ARGUMENT is passed to the built-in function.
     */
    public function testDefaultArgumentAsValueWithoutMock()
    {
        $this->defineFunction(__NAMESPACE__, "ucfirst");

        $result = call_user_func(__NAMESPACE__ . '\ucfirst', MockFunctionGenerator::DEFAULT_ARGUMENT);
        $this->assertSame("OptionalParameter", $result);
    }

    /**
     * Tests passing by reference, when the caller omits the last arguments.
     */
    public function testPassingByReferenceWithOmittedArguments()
    {
        $this->mockFunction(__NAMESPACE__, "preg_match", function ($pattern, $subject, &$matches = null) {
            $matches = ["expected"];
        });

        $matches = [];
        preg_match("/foo/", "foo", $matches);
        $this->assertSame(["expected"], $matches);
    }

    /**
     * Tests a partial application which omits optional arguments.
     *
     * @param string $partial  The partial application.
     * @param array  $expected The expected arguments of the mock.
     * @dataProvider provideTestPartialApplicationWithOmittedArguments
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTestPartialApplicationWithOmittedArguments')]
    public function testPartialApplicationWithOmittedArguments($partial, array $expected)
    {
        $this->skipWithoutPartialApplication();

        foreach (["rtrim", "number_format", "sprintf"] as $functionName) {
            $this->mockFunction(__NAMESPACE__, $functionName, function () {
                return func_get_args();
            });
        }

        $function = $this->buildPartialApplication($partial);
        $this->assertSame($expected, $function(1234.5));
    }

    /**
     * Returns test cases for testPartialApplicationWithOmittedArguments().
     *
     * @return array Test cases.
     */
    public static function provideTestPartialApplicationWithOmittedArguments()
    {
        return [
            "all optional parameters omitted" => ['rtrim(?, ...)', [1234.5]],
            "last optional parameters omitted" => ['number_format(?, 2, ...)', [1234.5, 2]],
            "variadic parameter" => ['sprintf(?, ...)', [1234.5]],
        ];
    }

    /**
     * Tests a partial application which omits an optional argument, when no mock is enabled.
     */
    public function testPartialApplicationWithOmittedArgumentWithoutMock()
    {
        $this->skipWithoutPartialApplication();

        $this->defineFunction(__NAMESPACE__, "rtrim");

        $function = $this->buildPartialApplication('rtrim("foo ", ...)');
        $this->assertSame("foo", $function());
    }

    /**
     * Builds a partial application in the namespace of this test.
     *
     * The syntax of a partial application is a parse error before PHP 8.6.
     *
     * @param string $partial The partial application.
     *
     * @return \Closure The partial application.
     */
    private function buildPartialApplication($partial)
    {
        return eval("namespace " . __NAMESPACE__ . "; return $partial;");
    }

    /**
     * Skips the test if PHP has no partial function application.
     */
    private function skipWithoutPartialApplication()
    {
        if (PHP_VERSION_ID < 80600) {
            $this->markTestSkipped("Partial function application needs PHP 8.6.");
        }
    }
}
