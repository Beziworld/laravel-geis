<?php

declare(strict_types=1);

use Beziworld\Geis\Data\Address;
use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Data\Document;
use Beziworld\Geis\Data\ServiceOption;
use Beziworld\Geis\Enums\LabelFormat;
use Beziworld\Geis\Support\Values;
use Carbon\CarbonImmutable;

it('builds repeated query keys and skips nulls', function (): void {
    expect(Values::query(['a' => ['1', '2'], 'b' => null, 'c' => true, 'd' => 'x y']))->toBe('a=1&a=2&c=true&d=x%20y')
        ->and(Values::query([]))->toBe('');
});

it('formats and parses dates in Central European time', function (): void {
    expect(Values::day(CarbonImmutable::parse('2026-11-04 23:30', 'UTC')))->toBe('2026-11-05T00:00:00')
        ->and(Values::dateTime(CarbonImmutable::parse('2026-07-01 08:00', 'UTC')))->toBe('2026-07-01T10:00:00')
        ->and(Values::parseDate('0001-01-01T00:00:00'))->toBeNull()
        ->and(Values::parseDate(null))->toBeNull()
        ->and(Values::parseDate('nonsense'))->toBeNull()
        ->and(Values::parseDate('2026-11-05T00:00:00')?->toIso8601String())->toBe('2026-11-05T00:00:00+01:00');
});

it('reads numbers as decimal strings', function (): void {
    expect(Values::decimal(['p' => 500.0], 'p'))->toBe('500.00')
        ->and(Values::decimal(['p' => 'x'], 'p'))->toBeNull()
        ->and(Values::amount('1 234,5'))->toBe('1234.50')
        ->and(fn() => Values::amount('abc'))->toThrow(InvalidArgumentException::class);
});

it('maps addresses from both key styles', function (): void {
    $api = Address::fromArray(['Name' => 'A', 'Street' => 'B', 'City' => 'C', 'ZipCode' => '1', 'Country' => 'cz']);
    $config = Address::fromArray(['name' => 'A', 'street' => 'B', 'city' => 'C', 'zip_code' => '1']);

    expect($api->country)->toBe('CZ')
        ->and($config->country)->toBe('PL')
        ->and($api->problems())->toBe([])
        ->and((new Address('', str_repeat('s', 51), 'C', '1'))->problems())->toBe(['name is required', 'street is longer than 50 characters']);
});

it('validates contacts', function (): void {
    expect((new Contact('Jan', '+48 600 700 800', 'jan@example.com'))->problems())->toBe([])
        ->and((new Contact(phone: '0048600700800'))->problems())->toBe([])
        ->and((new Contact(phone: '600700800'))->problems())->toHaveCount(1)
        ->and((new Contact())->isEmpty())->toBeTrue()
        ->and(Contact::fromArray(['FullName' => 'X'])->fullName)->toBe('X');
});

it('serialises service parameters positionally', function (): void {
    expect(ServiceOption::phoneNotification('+48 1')->toArray())->toMatchArray(['Code' => 'PHO', 'Parameter_1' => '+48 1', 'Parameter_8' => null])
        ->and(ServiceOption::sent('REF', 'KEY')->toArray())->toMatchArray(['Code' => 'RSE', 'Parameter_1' => 'REF', 'Parameter_2' => 'KEY']);
});

it('describes label formats', function (): void {
    expect(LabelFormat::Zpl->needsResolution())->toBeTrue()
        ->and(LabelFormat::Pdf->needsPosition())->toBeTrue()
        ->and(LabelFormat::Bmp->mimeType())->toBe('image/bmp')
        ->and(LabelFormat::PdfO->extension())->toBe('pdf')
        ->and(LabelFormat::Epl->extension())->toBe('epl');
});

it('decodes documents', function (): void {
    $document = Document::fromBase64(base64_encode('pdf'), LabelFormat::Pdf, '12/34');

    expect($document->content)->toBe('pdf')
        ->and($document->base64())->toBe(base64_encode('pdf'))
        ->and($document->filename())->toBe('label-1234.pdf')
        ->and(Document::fromBase64(null)->content)->toBe('');
});
