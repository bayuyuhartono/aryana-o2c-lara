<?php

namespace App\Domains\Reporting\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Decides where a signed-in user lands: the dashboard, or else the first index page they may read.
 */
class LandingRoute
{
    /**
     * Permission => route name, in priority order.
     *
     * @var array<string, string>
     */
    private const FALLBACKS = [
        'quotation.read' => 'quotations.index',
        'purchase_order.read' => 'purchase-orders.index',
        'delivery.read' => 'delivery-notes.index',
        'invoice.read' => 'invoices.index',
        'payment.read' => 'payments.index',
        'customer.read' => 'customers.index',
        'product.read' => 'products.index',
        'material.read' => 'materials.index',
        'report.read' => 'reports.index',
        'user.read' => 'users.index',
    ];

    /**
     * Route name to send the user to, or null when nothing is readable for them.
     */
    public function routeNameFor(User $user): ?string
    {
        if ($user->can('dashboard.read')) {
            return 'dashboard';
        }

        foreach (self::FALLBACKS as $permission => $routeName) {
            if (Route::has($routeName) && $user->can($permission)) {
                return $routeName;
            }
        }

        return null;
    }
}
