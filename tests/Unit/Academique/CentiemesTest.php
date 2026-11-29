<?php

use App\Support\Centiemes;

it('converts decimal values to hundredths without floating point errors', function (): void {
    expect(Centiemes::depuis('12'))->toBe(1200)
        ->and(Centiemes::depuis('12.5'))->toBe(1250)
        ->and(Centiemes::depuis('12,50'))->toBe(1250)
        ->and(Centiemes::depuis(12))->toBe(1200)
        ->and(Centiemes::depuis(12.5))->toBe(1250)
        ->and(Centiemes::depuis(0.1 + 0.2))->toBe(30)
        ->and(Centiemes::depuis('0.30'))->toBe(30)
        ->and(Centiemes::depuis('0'))->toBe(0)
        ->and(Centiemes::depuis('20.00'))->toBe(2000);
});

it('rejects invalid, negative or over-precise values', function (): void {
    foreach (['', 'abc', '-1', '1.234', '1e2', '1..2', ' ', null] as $valeur) {
        expect(Centiemes::depuis($valeur))->toBeNull();
    }
});

it('formats exact integers with the requested number of decimals', function (): void {
    expect(Centiemes::formater(12800000, 6))->toBe('12.800000')
        ->and(Centiemes::formater(11563411, 6))->toBe('11.563411')
        ->and(Centiemes::formater(0, 6))->toBe('0.000000')
        ->and(Centiemes::formater(3000, 2))->toBe('30.00')
        ->and(Centiemes::formater(5, 2))->toBe('0.05');
});
