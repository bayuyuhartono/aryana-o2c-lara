<?php

namespace App\Domains\Quotation\Http\Controllers;

use App\Domains\Quotation\Actions\ApproveQuotation;
use App\Domains\Quotation\Actions\DuplicateQuotation;
use App\Domains\Quotation\Actions\RejectQuotation;
use App\Domains\Quotation\Actions\SendQuotation;
use App\Domains\Quotation\Actions\VoidQuotation;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Validation errors from the actions redirect back to the detail page, which lists them.
 */
class QuotationStatusController extends Controller
{
    public function send(Request $request, Quotation $quotation, SendQuotation $sendQuotation): RedirectResponse
    {
        return $this->run($quotation, function () use ($request, $quotation, $sendQuotation): string {
            $sent = $sendQuotation->handle($quotation, $request->user());

            return __('Quotation :number has been sent.', ['number' => $sent->number]);
        });
    }

    public function approve(Request $request, Quotation $quotation, ApproveQuotation $approveQuotation): RedirectResponse
    {
        return $this->run($quotation, function () use ($request, $quotation, $approveQuotation): string {
            $approveQuotation->handle($quotation, $request->user());

            return __('The quotation has been marked as approved.');
        });
    }

    public function reject(Request $request, Quotation $quotation, RejectQuotation $rejectQuotation): RedirectResponse
    {
        $validated = $request->validate(['rejection_reason' => ['nullable', 'string', 'max:2000']]);

        return $this->run($quotation, function () use ($request, $quotation, $rejectQuotation, $validated): string {
            $rejectQuotation->handle($quotation, $request->user(), $validated['rejection_reason'] ?? null);

            return __('The quotation has been marked as rejected.');
        });
    }

    public function void(Request $request, Quotation $quotation, VoidQuotation $voidQuotation): RedirectResponse
    {
        $validated = $request->validate(
            ['void_reason' => ['required', 'string', 'max:2000']],
            attributes: ['void_reason' => __('void reason')],
        );

        return $this->run($quotation, function () use ($request, $quotation, $voidQuotation, $validated): string {
            $voidQuotation->handle($quotation, $request->user(), $validated['void_reason']);

            return __('The quotation has been voided.');
        });
    }

    public function duplicate(Request $request, Quotation $quotation, DuplicateQuotation $duplicateQuotation): RedirectResponse
    {
        $copy = $duplicateQuotation->handle($quotation, $request->user());

        return redirect()->route('quotations.show', $copy)->with('success', __('A new draft has been created from the quotation.'));
    }

    /**
     * @param  Closure(): string  $change  returns the success message
     */
    private function run(Quotation $quotation, Closure $change): RedirectResponse
    {
        try {
            $message = $change();
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('quotations.show', $quotation)->with('error', $exception->getMessage());
        }

        return redirect()->route('quotations.show', $quotation)->with('success', $message);
    }
}
