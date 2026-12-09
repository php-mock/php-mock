<?php

namespace phpmock\generator;

use ArgumentCountError;
use phpmock\Mock;
use phpmock\MockRegistry;
use ReflectionFunction;
use ReflectionParameter;
use SebastianBergmann\Template\Template;

/**
 * Generates the mock function.
 *
 * @author Markus Malkusch <markus@malkusch.de>
 * @link bitcoin:1335STSwu9hST4vcMRppEPgENMHD2r1REK Donations
 * @license http://www.wtfpl.net/txt/copying/ WTFPL
 * @internal
 */
class MockFunctionGenerator
{
    /**
     * @var string The internal name for optional parameters.
     */
    const DEFAULT_ARGUMENT = "optionalParameter";

    /**
     * @var Mock The mock.
     */
    private $mock;

    /**
     * @var Template The function template.
     */
    private $template;

    /**
     * Sets the mock.
     *
     * @param Mock $mock The mock.
     */
    public function __construct(Mock $mock)
    {
        $this->mock     = $mock;
        $this->template = new Template(__DIR__ . '/function.tpl');
    }

    /**
     * Defines the mock function.
     *
     * @SuppressWarnings(PHPMD)
     */
    public function defineFunction()
    {
        $name = $this->mock->getName();

        $parameterBuilder = new ParameterBuilder();
        $parameterBuilder->build($name);

        $data = [
            "namespace" => $this->mock->getNamespace(),
            "name"      => $name,
            "fqfn"      => $this->mock->getFQFN(),
            "signatureParameters"   => $parameterBuilder->getSignatureParameters(),
            "bodyParameters"        => $parameterBuilder->getBodyParameters(),
        ];
        $this->template->setVar($data, false);
        $definition = $this->template->render();

        eval($definition);
    }

    /**
     * Removes the optional arguments which the caller omitted.
     *
     * The generated function doesn't need this method. Integrations call it
     * to remove the default arguments of their own function delegates.
     *
     * @param array $arguments The arguments.
     */
    public static function removeDefaultArguments(&$arguments)
    {
        // Only the last arguments can be omitted. Any other one was passed.
        $keys = array_keys($arguments);
        for ($index = count($keys) - 1; $index >= 0; $index--) {
            if ($arguments[$keys[$index]] !== self::DEFAULT_ARGUMENT) {
                return;
            }
            unset($arguments[$keys[$index]]);
        }
    }

    /**
     * Removes the default arguments which a partial application passed.
     *
     * The closure of a partial application with a variadic placeholder, like
     * rtrim("foo", ...), passes the default value of every optional parameter
     * its caller omitted. So the last arguments hold DEFAULT_ARGUMENT, and
     * the count of the passed arguments doesn't tell that they were omitted.
     *
     * @param string $functionName The function name.
     * @param array  $arguments    The arguments.
     */
    private static function removeForwardedDefaultArguments($functionName, &$arguments)
    {
        if (PHP_VERSION_ID < 80600) {
            // Without partial application the caller passed the last argument.
            return;
        }

        $parameters = null;
        for ($position = count($arguments) - 1; $position >= 0; $position--) {
            if ($arguments[$position] !== self::DEFAULT_ARGUMENT) {
                return;
            }
            if ($parameters === null) {
                // Reflection is slow, and most calls don't end with DEFAULT_ARGUMENT.
                $parameters = self::getOptionalParameters($functionName);
            }
            if (!isset($parameters[$position])) {
                // A required or a variadic parameter has no default value.
                return;
            }
            unset($arguments[$position]);
        }
    }

    /**
     * Replaces skipped optional arguments with their default values.
     *
     * A call with named arguments can skip an optional parameter and still
     * pass a later one. Such a parameter holds DEFAULT_ARGUMENT.
     *
     * @param string $functionName The function name.
     * @param array  $arguments    The arguments up to the last passed one.
     *
     * @throws ArgumentCountError If the default value of a skipped parameter is not known.
     */
    private static function replaceSkippedArguments($functionName, &$arguments)
    {
        if (PHP_VERSION_ID < 80000) {
            // Without named arguments no argument can be skipped.
            return;
        }

        // The last argument was passed, so it can't be a skipped one.
        $lastPassed = count($arguments) - 1;

        $parameters = null;
        for ($position = 0; $position < $lastPassed; $position++) {
            if ($arguments[$position] !== self::DEFAULT_ARGUMENT) {
                continue;
            }
            if ($parameters === null) {
                // Reflection is slow, and most calls don't skip an argument.
                $parameters = self::getOptionalParameters($functionName);
            }
            if (isset($parameters[$position])) {
                $arguments[$position] = self::getDefaultValue($parameters[$position]);
            }
        }
    }

    /**
     * Returns the optional parameters of a function.
     *
     * @param string $functionName The function name.
     *
     * @return ReflectionParameter[] The optional parameters, indexed by their position.
     */
    private static function getOptionalParameters($functionName)
    {
        if (!function_exists($functionName)) {
            // The mock function has no parameters which could be skipped.
            return [];
        }

        $function = new ReflectionFunction($functionName);

        return array_filter($function->getParameters(), function (ReflectionParameter $parameter) {
            return $parameter->isOptional() && !$parameter->isVariadic();
        });
    }

    /**
     * Returns the default value of a skipped parameter.
     *
     * @param ReflectionParameter $parameter The skipped parameter.
     *
     * @return mixed The default value.
     * @throws ArgumentCountError If the default value is not known.
     */
    private static function getDefaultValue(ReflectionParameter $parameter)
    {
        if (!$parameter->isDefaultValueAvailable()) {
            throw new ArgumentCountError(sprintf(
                '%s(): Argument #%d ($%s) must be passed explicitly, because the default value is not known',
                $parameter->getDeclaringFunction()->getName(),
                $parameter->getPosition() + 1,
                $parameter->getName()
            ));
        }

        return $parameter->getDefaultValue();
    }

    /**
     * Calls the enabled mock, or the built-in function otherwise.
     *
     * @param string $functionName The function name.
     * @param string $fqfn         The fully qualified function name.
     * @param array  $arguments    The arguments up to the last passed one.
     *
     * @return mixed The result of the called function.
     * @see Mock::define()
     * @SuppressWarnings(PHPMD)
     */
    public static function call($functionName, $fqfn, &$arguments)
    {
        $registry = MockRegistry::getInstance();
        $mock     = $registry->getMock($fqfn);

        self::removeForwardedDefaultArguments($functionName, $arguments);
        self::replaceSkippedArguments($functionName, $arguments);

        if (empty($mock)) {
            // call the built-in function if the mock was not enabled.
            return call_user_func_array($functionName, $arguments);
        } else {
            // call the mock function.
            return $mock->call($arguments);
        }
    }
}
