<?php

use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('numbers follow the CODE-ACM/YYYY/MM/XXX format for each document type', function (DocumentType $documentType, string $expectedNumber) {
    $number = app(GenerateDocumentNumber::class)->handle($documentType, Carbon::parse('2026-12-15'));

    expect($number)->toBe($expectedNumber);
})->with([
    'quotation' => [DocumentType::Quotation, 'QT-ACM/2026/12/001'],
    'purchase order' => [DocumentType::PurchaseOrder, 'PO-ACM/2026/12/001'],
    'delivery note' => [DocumentType::DeliveryNote, 'SJ-ACM/2026/12/001'],
    'invoice' => [DocumentType::Invoice, 'INV-ACM/2026/12/001'],
    'receipt' => [DocumentType::Receipt, 'KW-ACM/2026/12/001'],
]);

test('numbers are sequential within the same month without duplicates', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);
    $documentDate = Carbon::parse('2026-12-01');

    $numbers = collect(range(1, 3))
        ->map(fn () => $generateDocumentNumber->handle(DocumentType::Invoice, $documentDate));

    expect($numbers->all())->toBe([
        'INV-ACM/2026/12/001',
        'INV-ACM/2026/12/002',
        'INV-ACM/2026/12/003',
    ]);
});

test('counters are separate for each document type', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);
    $documentDate = Carbon::parse('2026-12-10');

    $generateDocumentNumber->handle(DocumentType::Invoice, $documentDate);
    $generateDocumentNumber->handle(DocumentType::Invoice, $documentDate);

    expect($generateDocumentNumber->handle(DocumentType::DeliveryNote, $documentDate))->toBe('SJ-ACM/2026/12/001')
        ->and($generateDocumentNumber->handle(DocumentType::Invoice, $documentDate))->toBe('INV-ACM/2026/12/003');
});

test('numbers reset each month and year based on the document date', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);

    $generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-30'));
    $generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-30'));

    expect($generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-12-01')))->toBe('INV-ACM/2026/12/001')
        ->and($generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2027-01-02')))->toBe('INV-ACM/2027/01/001');
});

test('backdated documents use the counter for the document date month, not the input month', function () {
    $this->travelTo(Carbon::parse('2026-12-09'));
    $generateDocumentNumber = app(GenerateDocumentNumber::class);

    $generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-20'));
    $generateDocumentNumber->handle(DocumentType::Invoice, now());

    expect($generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-28')))->toBe('INV-ACM/2026/11/002')
        ->and($generateDocumentNumber->handle(DocumentType::Invoice, now()))->toBe('INV-ACM/2026/12/002');
});

test('issued numbers are not reused even when the document is voided', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);
    $documentDate = Carbon::parse('2026-12-01');

    $generateDocumentNumber->handle(DocumentType::Quotation, $documentDate);

    expect($generateDocumentNumber->handle(DocumentType::Quotation, $documentDate))->toBe('QT-ACM/2026/12/002');
});
