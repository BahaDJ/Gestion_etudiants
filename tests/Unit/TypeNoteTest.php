<?php

use App\Enums\TypeNote;

it('exposes the values allowed by the notes.type CHECK constraint', function (): void {
    expect(TypeNote::values())->toBe(['DS', 'EXAMEN', 'TP']);
});

it('normalises user input case-insensitively', function (): void {
    expect(TypeNote::fromInput(' ds '))->toBe(TypeNote::DS)
        ->and(TypeNote::fromInput('Examen'))->toBe(TypeNote::EXAMEN)
        ->and(TypeNote::fromInput('tp'))->toBe(TypeNote::TP)
        ->and(TypeNote::fromInput('oral'))->toBeNull()
        ->and(TypeNote::fromInput(null))->toBeNull()
        ->and(TypeNote::fromInput(12))->toBeNull();
});
