<?php
/**
 *   php tests/run.php            all tests
 *   php tests/run.php T06        tests whose name starts with T06
 *   php tests/run.php --verbose  also print the "Actual result" text of each test (copied to report section 5.1)
 * WARNING: every test re-imports database/SaigonBiteF3.sql, i.e. it deletes and re-creates saigonbitef3.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/AllTests.php';

use SaigonBite\Tests\AllTests;

$args = array_slice($argv, 1);
$verbose = in_array('--verbose', $args, true);
$args = array_values(array_filter($args, fn ($a) => $a !== '--verbose'));
$filter = $args[0] ?? '';
$failed = 0;
$passed = 0;
$class = new ReflectionClass(AllTests::class);
foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
    if (!preg_match('/^t\d\d_/', $m->getName()) || ($filter !== '' && stripos($m->getName(), $filter) !== 0)) {
        continue;
    }
    $test = new AllTests();
    $status = 'PASS';
    $message = '';
    try {
        $test->setUp();
        $m->invoke($test);
    } catch (Throwable $e) {
        $status = 'FAIL';
        $message = get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        $failed++;
    }
    preg_match('/^t(\d\d)_/', $m->getName(), $mm);
    $id = 'T-' . $mm[1];
    $passed += $status === 'PASS' ? 1 : 0;
    printf("%-5s %-4s %s%s\n", $id, $status, $m->getName(), $message ? "\n      $message" : '');
    #verbose
    if ($verbose && $status === 'PASS') {
        echo '      ' . $test->observed() . "\n";
    }
}
printf("\n%d tests, %d passed, %d failed\n", $passed + $failed, $passed, $failed);
exit($failed ? 1 : 0);
