<?php

use App\Domains\Shared\Contracts\HasStatusBadge;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('id');
});

enum BladeComponentsTestStatus: string implements HasStatusBadge
{
    case Closed = 'closed';

    public function label(): string
    {
        return 'Lunas (Closed)';
    }

    public function badgeClass(): string
    {
        return 'badge-success';
    }
}

describe('ui.table', function () {
    test('shows the empty message instead of a table when there is no data', function () {
        $this->blade(
            '<x-ui.table :empty="true" empty-message="No orders yet."><x-slot:head><th>No.</th></x-slot:head></x-ui.table>',
        )
            ->assertSee('No orders yet.')
            ->assertDontSee('<table', escape: false);
    });

    test('renders the head and rows when there is data', function () {
        $this->blade(
            '<x-ui.table :empty="false" empty-message="No orders yet."><x-slot:head><th>No.</th></x-slot:head><tr><td>QT-ACM/2026/12/001</td></tr></x-ui.table>',
        )
            ->assertSee('<table class="table table-zebra">', escape: false)
            ->assertSeeInOrder(['<thead>', '<th>No.</th>', '<tbody>', 'QT-ACM/2026/12/001'], escape: false)
            ->assertDontSee('No orders yet.');
    });
});

test('default component texts are translated', function () {
    $this->blade('<x-ui.table :empty="true" />')->assertSee('Belum ada data.');

    $this->blade('<x-ui.confirm-modal id="delete-order-8" action="https://acm.test/orders/8" />')
        ->assertSee('Yakin hapus?')
        ->assertSee('Batal');
});

describe('ui.status-badge', function () {
    test('uses the label and badge class of a status enum', function () {
        $this->blade('<x-ui.status-badge :status="$status" />', ['status' => BladeComponentsTestStatus::Closed])
            ->assertSee('badge-success', escape: false)
            ->assertSee('Lunas (Closed)');
    });

    test('maps a tone to the full daisyUI badge class', function (string $tone, string $expectedClass) {
        $this->blade('<x-ui.status-badge :tone="$tone">Partial</x-ui.status-badge>', ['tone' => $tone])
            ->assertSee('class="badge badge-soft whitespace-nowrap '.$expectedClass.'"', escape: false)
            ->assertSee('Partial');
    })->with([
        'primary' => ['primary', 'badge-primary'],
        'info' => ['info', 'badge-info'],
        'success' => ['success', 'badge-success'],
        'warning' => ['warning', 'badge-warning'],
        'error' => ['error', 'badge-error'],
        'unknown tone falls back to neutral' => ['purple', 'badge-neutral'],
    ]);
});

describe('ui.confirm-modal', function () {
    test('spoofs the method and includes a csrf token for non-POST actions', function () {
        $view = $this->blade(
            '<x-ui.confirm-modal id="delete-order-7" action="https://acm.test/orders/7" />',
        );

        $view->assertSee('<dialog id="delete-order-7"', escape: false)
            ->assertSee('<form method="POST" action="https://acm.test/orders/7">', escape: false)
            ->assertSee('<input type="hidden" name="_method" value="DELETE">', escape: false)
            ->assertSee('name="_token"', escape: false);
    });

    test('posts without method spoofing when the method is POST', function () {
        $this->blade(
            '<x-ui.confirm-modal id="void-invoice" action="https://acm.test/invoices/3/void" method="POST" title="Void invoice?" confirm="Yes, void" />',
        )
            ->assertSee('<form method="POST" action="https://acm.test/invoices/3/void">', escape: false)
            ->assertSee('name="_token"', escape: false)
            ->assertDontSee('name="_method"', escape: false)
            ->assertSee('Void invoice?')
            ->assertSee('Yes, void');
    });
});

describe('ui.field', function () {
    test('shows the validation error and error class when the field has an error', function () {
        $this->withViewErrors(['email' => 'These credentials do not match our records.'])
            ->blade('<x-ui.field name="email" label="Email" type="email" />')
            ->assertSee('input w-full input-error', escape: false)
            ->assertSee('aria-invalid="true"', escape: false)
            ->assertSee('These credentials do not match our records.');
    });

    test('has no error styling when the field is valid', function () {
        $this->withViewErrors(['password' => 'This field is required.'])
            ->blade('<x-ui.field name="email" label="Email" type="email" />')
            ->assertDontSee('input-error', escape: false)
            ->assertDontSee('This field is required.');
    });

    test('refills old input but never the password', function () {
        session()->flashInput(['email' => 'budi@acm.local', 'password' => 'old-secret']);
        request()->setLaravelSession(session()->driver());

        $this->withViewErrors([])
            ->blade('<x-ui.field name="email" label="Email" type="email" />')
            ->assertSee('value="budi@acm.local"', escape: false);

        $this->blade('<x-ui.field name="password" label="Password" type="password" />')
            ->assertDontSee('old-secret')
            ->assertDontSee('value=', escape: false);
    });
});
