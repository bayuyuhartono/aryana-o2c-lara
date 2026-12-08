<?php

use App\Domains\Shared\Actions\GenerateDocumentNumber;
use App\Domains\Shared\Enums\DocumentType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

test('nomor mengikuti format KODE-ACM/YYYY/MM/XXX untuk tiap jenis dokumen', function (DocumentType $documentType, string $expectedNumber) {
    $number = app(GenerateDocumentNumber::class)->handle($documentType, Carbon::parse('2026-12-15'));

    expect($number)->toBe($expectedNumber);
})->with([
    'quotation' => [DocumentType::Quotation, 'QT-ACM/2026/12/001'],
    'purchase order' => [DocumentType::PurchaseOrder, 'PO-ACM/2026/12/001'],
    'surat jalan' => [DocumentType::DeliveryNote, 'SJ-ACM/2026/12/001'],
    'invoice' => [DocumentType::Invoice, 'INV-ACM/2026/12/001'],
    'kwitansi' => [DocumentType::Receipt, 'KW-ACM/2026/12/001'],
]);

test('nomor berurutan dalam bulan yang sama tanpa duplikat', function () {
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

test('counter terpisah per jenis dokumen', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);
    $documentDate = Carbon::parse('2026-12-10');

    $generateDocumentNumber->handle(DocumentType::Invoice, $documentDate);
    $generateDocumentNumber->handle(DocumentType::Invoice, $documentDate);

    expect($generateDocumentNumber->handle(DocumentType::DeliveryNote, $documentDate))->toBe('SJ-ACM/2026/12/001')
        ->and($generateDocumentNumber->handle(DocumentType::Invoice, $documentDate))->toBe('INV-ACM/2026/12/003');
});

test('nomor reset tiap bulan dan tahun berdasarkan tanggal dokumen', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);

    $generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-30'));
    $generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-30'));

    expect($generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-12-01')))->toBe('INV-ACM/2026/12/001')
        ->and($generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2027-01-02')))->toBe('INV-ACM/2027/01/001');
});

test('dokumen bertanggal mundur memakai counter bulan tanggal dokumen, bukan bulan input', function () {
    $this->travelTo(Carbon::parse('2026-12-09'));
    $generateDocumentNumber = app(GenerateDocumentNumber::class);

    $generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-20'));
    $generateDocumentNumber->handle(DocumentType::Invoice, now());

    expect($generateDocumentNumber->handle(DocumentType::Invoice, Carbon::parse('2026-11-28')))->toBe('INV-ACM/2026/11/002')
        ->and($generateDocumentNumber->handle(DocumentType::Invoice, now()))->toBe('INV-ACM/2026/12/002');
});

test('nomor yang sudah diambil tidak dipakai ulang walau dokumennya batal', function () {
    $generateDocumentNumber = app(GenerateDocumentNumber::class);
    $documentDate = Carbon::parse('2026-12-01');

    $generateDocumentNumber->handle(DocumentType::Quotation, $documentDate);

    expect($generateDocumentNumber->handle(DocumentType::Quotation, $documentDate))->toBe('QT-ACM/2026/12/002');
});
