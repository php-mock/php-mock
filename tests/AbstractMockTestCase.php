<?php // phpcs:ignore PSR1.Files.SideEffects.FoundWithSymbols

namespace phpmock;

use PHPUnit\Framework\TestCase;

// When class is used in related repositories we need to add autoloader for PHPUnit 8 compatibility
if (!trait_exists(TestCaseTrait::class)) {
    require __DIR__ . '/../tests/autoload.php';
}

/**
 * Common tests for mocks.
 *
 * @author Markus Malkusch <markus@malkusch.de>
 * @link bitcoin:1335STSwu9hST4vcMRppEPgENMHD2r1REK Donations
 * @license http://www.wtfpl.net/txt/copying/ WTFPL
 * @see Mock
 */
abstract class AbstractMockTestCase extends TestCase
{
    use TestCaseTrait;

    /**
     * Disable all mocks.
     */
    abstract protected function disableMocks();

    /**
     * Builds an enabled function mock.
     *
     * @param string   $namespace    The namespace.
     * @param string   $functionName The function name.
     * @param callable $function     The function mock.
     */
    abstract protected function mockFunction($namespace, $functionName, callable $function);

    /**
     * Defines the function mock.
     *
     * @param string   $namespace    The namespace.
     * @param string   $functionName The function name.
     */
    abstract protected function defineFunction($namespace, $functionName);

    protected function tearDownCompat()
    {
        parent::tearDown();

        $this->disableMocks();
    }

    /**
     * Tests mocking a function without parameters.
     */
    public function testMockFunctionWithoutParameters()
    {
        $this->mockFunction(__NAMESPACE__, "getmyuid", function () {
            return 1234;
        });
        $this->assertEquals(1234, getmyuid());
    }

    /**
     * Tests mocking a previously mocked function again.
     * @depends testMockFunctionWithoutParameters
     */
    #[\PHPUnit\Framework\Attributes\Depends('testMockFunctionWithoutParameters')]
    public function testRedefine()
    {
        $this->mockFunction(__NAMESPACE__, "getmyuid", function () {
            return 5;
        });
        $this->assertEquals(5, getmyuid());
    }

    /**
     * Tests mocking a function without parameters.
     */
    public function testMockFunctionWithParameters()
    {
        $this->mockFunction(__NAMESPACE__, "rand", function ($min, $max) {
            return $max;
        });
        $this->assertEquals(1234, rand(1, 1234));
    }

    /**
     * Tests mocking of an undefined function.
     */
    public function testUndefinedFunction()
    {
        $this->assertFalse(function_exists("testUndefinedFunction"));
        $this->mockFunction(__NAMESPACE__, "testUndefinedFunction", function ($arg) {
            return $arg + 1;
        });
        $result = testUndefinedFunction(1);
        $this->assertEquals(2, $result);
    }

    /**
     * Tests failing enabling an already enabled mock.
     */
    public function testFailEnable()
    {
        $name = "testFailEnable";
        $this->mockFunction(__NAMESPACE__, $name, "sqrt");

        $this->expectException(MockEnabledException::class);
        $this->mockFunction(__NAMESPACE__, $name, "sqrt");
    }

    /**
     * Tests passing by value.
     */
    public function testPassingByValue()
    {
        $this->mockFunction(__NAMESPACE__, "testPassingByValue", function ($a) {
            return $a + 1;
        });

        // Tests passing directly the value.
        $this->assertEquals(3, testPassingByValue(2));
    }

    /**
     * Test passing by reference.
     */
    public function testPassingByReference()
    {
        $this->mockFunction(__NAMESPACE__, "exec", function ($a, &$b, &$c) {
            $a   = "notExpected";
            $b[] = "test1";
            $b[] = "test2";
            $c = "test";
        });

        $noReference = "expected";
        $b = [];
        $c = "";

        exec($noReference, $b, $c);
        $this->assertEquals(["test1", "test2"], $b);
        $this->assertEquals("test", $c);
        $this->assertEquals("test", $c);
        $this->assertEquals("expected", $noReference);
    }

    /**
     * Tests that the mock preserves the default argument
     */
    public function testPreserveArgumentDefaultValue()
    {
        $functionName = $this->buildPrivateFunctionName("testPreserveArgumentDefaultValue");

        eval("
            function $functionName(\$b = \"default\") {
                return \$b;
            }
        ");

        $this->mockFunction(
            __NAMESPACE__,
            $functionName,
            function ($arg = "expected") {
                return $arg;
            }
        );

        $fqfn   = __NAMESPACE__ . "\\$functionName";
        $result = $fqfn();
        $this->assertEquals("expected", $result);
    }

    /**
     * Tests that the disabled mock uses the default argument of the original function.
     * @depends testPreserveArgumentDefaultValue
     */
    #[\PHPUnit\Framework\Attributes\Depends('testPreserveArgumentDefaultValue')]
    public function testResetToDefaultArgumentOfOriginalFunction()
    {
        $functionName = $this->buildPrivateFunctionName("testPreserveArgumentDefaultValue");
        $result       = $functionName();
        $this->assertEquals("default", $result);
    }

    /**
     * Tests some methods which use the varname "...".
     */
    public function testCVariadic()
    {
        $this->mockFunction(__NAMESPACE__, "min", "max");

        $this->assertEquals(2, min(2, 1));
        $this->assertEquals(2, min([2, 1]));
    }

    /**
     * Tests some methods which use the varname "..." after a mock was defined.
     * @depends testCVariadic
     */
    #[\PHPUnit\Framework\Attributes\Depends('testCVariadic')]
    public function testCVariadicReset()
    {
        $this->assertEquals(1, min(2, 1));
        $this->assertEquals(1, min([2, 1]));
    }

    /**
     * Tests a named argument which skips optional parameters.
     */
    public function testNamedArgumentAfterSkippedParameters()
    {
        $this->skipWithoutNamedArguments();

        $this->mockFunction(__NAMESPACE__, "number_format", function () {
            return func_get_args();
        });

        $result = call_user_func_array(
            __NAMESPACE__ . '\number_format',
            [1234.5, "thousands_separator" => " "]
        );
        $this->assertSame([1234.5, 0, ".", " "], $result);
    }

    /**
     * Tests a named argument which skips an optional parameter, when no mock is enabled.
     */
    public function testNamedArgumentAfterSkippedParameterWithoutMock()
    {
        $this->skipWithoutNamedArguments();

        $this->defineFunction(__NAMESPACE__, "str_pad");

        $result = call_user_func_array(
            __NAMESPACE__ . '\str_pad',
            ["a", 3, "pad_type" => STR_PAD_LEFT]
        );
        $this->assertSame("  a", $result);
    }

    /**
     * Tests a named argument which skips a parameter passed by reference.
     *
     * An integration which can't pass by reference skips testPassingByReference(),
     * and this test with it.
     *
     * @depends testPassingByReference
     */
    #[\PHPUnit\Framework\Attributes\Depends('testPassingByReference')]
    public function testNamedArgumentByReferenceAfterSkippedParameter()
    {
        $this->skipWithoutNamedArguments();

        $this->mockFunction(__NAMESPACE__, "exec", function ($command, &$output = null, &$resultCode = null) {
            $output     = ["notExpected"];
            $resultCode = 123;
        });

        $resultCode = 0;
        call_user_func_array(
            __NAMESPACE__ . '\exec',
            ["foo", "result_code" => &$resultCode]
        );
        $this->assertSame(123, $resultCode);
    }

    /**
     * Tests a named argument which skips a parameter without a known default value.
     */
    public function testNamedArgumentAfterSkippedParameterWithUnknownDefault()
    {
        $this->skipWithoutNamedArguments();

        $this->defineFunction(__NAMESPACE__, "mt_rand");

        $this->expectException(\ArgumentCountError::class);
        $this->expectExceptionMessage('Argument #1 ($min) must be passed explicitly');
        call_user_func_array(__NAMESPACE__ . '\mt_rand', ["max" => 1]);
    }

    /**
     * Skips the test if PHP has no named arguments.
     *
     * The tests pass named arguments as string keys to call_user_func_array(),
     * as the syntax of a named argument is a parse error before PHP 8.
     */
    private function skipWithoutNamedArguments()
    {
        if (PHP_VERSION_ID < 80000) {
            $this->markTestSkipped("Named arguments need PHP 8.");
        }
    }

    /**
     * Setup a mock for testDisable().
     */
    public function testDisableSetup()
    {
        $this->mockFunction(__NAMESPACE__, "rand", function () {
            return 1234;
        });
        $this->mockFunction(__NAMESPACE__, "mt_rand", function () {
            return 1234;
        });
        $this->assertEquals(1234, rand());
        $this->assertEquals(1234, mt_rand());
    }

    /**
     * Tests disable().
     * @depends testDisableSetup
     */
    #[\PHPUnit\Framework\Attributes\Depends('testDisableSetup')]
    public function testDisable()
    {
        $this->assertNotEquals(1234, rand());
        $this->assertNotEquals(1234, mt_rand());
    }

    /**
     * Tests mocking the function implicitely defines the function.
     */
    public function testImplicitDefine()
    {
        $functionName = $this->buildPrivateFunctionName("testDefine");
        $fqfn         = __NAMESPACE__ . "\\$functionName";
        $this->assertFalse(function_exists($fqfn));
        $this->mockFunction(__NAMESPACE__, $functionName, "sqrt");
        $this->assertTrue(function_exists($fqfn));
    }

    /**
     * Tests explicit function defining.
     */
    public function testExplicitDefine()
    {
        $this->defineFunction(__NAMESPACE__, "escapeshellcmd");
        $this->escapeshellcmd("foo");

        $this->mockFunction(__NAMESPACE__, "escapeshellcmd", function () {
            return "bar";
        });

        $this->assertEquals("bar", self::escapeshellcmd("foo"));
    }

    /**
     * Returns the built-in call to escapeshellcmd().
     *
     * @param string $command Shell command.
     *
     * @return string The built-in call.
     */
    private function escapeshellcmd($command)
    {
        return escapeshellcmd($command);
    }

    /**
     * Builds a function name which is has a postfix for the current class.
     *
     * @param string $name The function name.
     *
     * @return string The function name.
     */
    private function buildPrivateFunctionName($name)
    {
        return $name . str_replace("\\", "_", get_class($this));
    }

    /**
     * Tests declaring repeatedly a mock with enabled backupStaticAttributes.
     * @backupStaticAttributes
     * @dataProvider provideTestBackupStaticAttributes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideTestBackupStaticAttributes')]
    #[\PHPUnit\Framework\Attributes\BackupStaticProperties(true)]
    public function testBackupStaticAttributes()
    {
        $this->mockFunction(__NAMESPACE__, "testBackupStaticAttributes", "sqrt");
        $this->assertEquals(2, testBackupStaticAttributes(4));
    }

    /**
     * Just repeat testBackupStaticAttributes a few times.
     *
     * @return array Test cases.
     */
    public static function provideTestBackupStaticAttributes()
    {
        return [
            [], [], [], [], [], [], [], [], [], [], [], []
        ];
    }

    /**
     * Tests the mock in a separate process.
     * @runInSeparateProcess
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testRunInSeparateProcess()
    {
        $this->mockFunction(__NAMESPACE__, "time", function () {
            return 123;
        });
        $this->assertEquals(123, time());
    }
}
