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
     * Removes optional arguments.
     *
     * @param array $arguments The arguments.
     */
    public static function removeDefaultArguments(&$arguments)
    {
        foreach ($arguments as $key => $argument) {
            if ($argument === self::DEFAULT_ARGUMENT) {
                unset($arguments[$key]);
            }
        }
    }

    /**
     * Replaces skipped optional arguments with their default values.
     *
     * A call with named arguments can skip an optional parameter and still
     * pass a later one. Removing the skipped argument would move the later
     * ones to a wrong position.
     *
     * @param string $functionName The function name.
     * @param array  $arguments    The arguments.
     *
     * @throws ArgumentCountError If the default value of a skipped parameter is not known.
     */
    private static function replaceSkippedArguments($functionName, &$arguments)
    {
        if (PHP_VERSION_ID < 80000) {
            // Without named arguments only the last arguments can be omitted.
            return;
        }

        // Arguments after the last passed one were omitted, not skipped.
        $lastPassed = count($arguments) - 1;
        while ($lastPassed >= 0 && $arguments[$lastPassed] === self::DEFAULT_ARGUMENT) {
            $lastPassed--;
        }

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
     * @param array  $arguments    The arguments.
     *
     * @return mixed The result of the called function.
     * @see Mock::define()
     * @SuppressWarnings(PHPMD)
     */
    public static function call($functionName, $fqfn, &$arguments)
    {
        $registry = MockRegistry::getInstance();
        $mock     = $registry->getMock($fqfn);

        self::replaceSkippedArguments($functionName, $arguments);
        self::removeDefaultArguments($arguments);

        if (empty($mock)) {
            // call the built-in function if the mock was not enabled.
            return call_user_func_array($functionName, $arguments);
        } else {
            // call the mock function.
            return $mock->call($arguments);
        }
    }
}
