<?php
declare(strict_types=1);

require dirname(__DIR__).'/bootstrap.php';

use Anbar\Domain\Amount;
use Anbar\Domain\Quantity;
use Anbar\Domain\Fefo;
use Anbar\Domain\Cheque;

$fixture = json_decode(file_get_contents(dirname(__DIR__, 2).'/tests/fixtures/domain/golden.json'), true, 512, JSON_THROW_ON_ERROR);
$checked = 0;
$failed = 0;
foreach ($fixture['rules'] as $rule) {
    foreach ($rule['cases'] as $case) {
        if (!$case['php_domain']) { continue; }
        $label = $rule['id'].'/'.$case['id'];
        $expectedError = $case['error'] ?? false;
        $actual = null;
        $caught = null;
        try {
            $actual = match ($case['operation']) {
                'quantity' => array_intersect_key(Quantity::parse(...$case['args']), ['base'=>true,'thousandths'=>true]),
                'customLabel' => Quantity::customLabel(...$case['args']),
                'lineTotal' => Amount::lineTotal(...$case['args']),
                'ratioHalfUp' => Amount::ratioHalfUp(...$case['args']),
                'sum' => Amount::sum(...$case['args']),
                'suggestedPrice' => Amount::suggestedPrice(...$case['args']),
                'returnShare' => Amount::returnShare(...$case['args']),
                'invoiceOutstanding' => Amount::invoiceOutstanding(...$case['args']),
                'customerBalance' => Amount::customerBalance(...$case['args']),
                'fefo' => Fefo::allocate(...$case['args']),
                'date' => Fefo::date(...$case['args']),
                'cheque' => Cheque::allowed(...$case['args']),
                default => throw new LogicException('Unrecognized fixture operation.'),
            };
        } catch (DomainException $exception) {
            $caught = $exception;
        }
        $ok = $expectedError ? $caught !== null : $caught === null && $actual === $case['expect'];
        ++$checked;
        if (!$ok) {
            ++$failed;
            fwrite(STDERR, 'FAIL '.$label.': '.json_encode(['actual'=>$actual,'error'=>$caught?->getMessage(),'expected'=>$case['expect']??'DomainException'], JSON_UNESCAPED_UNICODE).PHP_EOL);
        }
    }
}
// The fixture registry covers all 20 rules. Registry coverage is not MySQL acceptance.
if (array_column($fixture['rules'], 'id') !== array_map(static fn(int $i): string => sprintf('D%02d', $i), range(1, 20))) {
    ++$failed;
    fwrite(STDERR, "FAIL fixture rule trace is incomplete.\n");
}
echo json_encode(['suite'=>'php-domain-goldens','cases'=>$checked,'failures'=>$failed,'database_tests'=>false], JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed === 0 ? 0 : 1);
