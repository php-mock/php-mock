namespace {namespace};

use phpmock\generator\MockFunctionGenerator;

function {name}({signatureParameters})
{
    // The caller omitted the parameters after the last passed argument.
    $arguments = \array_slice([{bodyParameters}], 0, \func_num_args());

    $variadics = \array_slice(\func_get_args(), \count($arguments));
    $arguments = \array_merge($arguments, $variadics);

    return MockFunctionGenerator::call(
        '{name}',
        '{fqfn}',
        $arguments
    );
}