<?php

namespace App\Http\Middleware;

use App\Actions\User\ShopUserCheckAction;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Spatie\Permission\Models\Permission;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'unreadMessageCounts' => fn () => $this->unreadMessageCounts($request),
            // Shop user permissions and settings
            ...app(ShopUserCheckAction::class)->execute(),
            'cart' => fn () => array_values(
                $request->session()->get('cart', [])
            ),
            'cartCount' => fn () => collect(
                $request->session()->get('cart', [])
            )->sum('quantity'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }

    private function unreadMessageCounts(Request $request): array
    {
        $counts = [
            'orders' => 0,
            'livechat' => 0,
            'canViewOrders' => false,
            'canViewLivechat' => false,
        ];

        $user = $request->user();
        if (! $user) {
            return $counts;
        }

        $permissions = Permission::query()
            ->whereIn('name', ['canGetAllOrderChat', 'livechatDashboard'])
            ->get()
            ->keyBy('name');

        $orderPermission = $permissions->get('canGetAllOrderChat');
        if ($orderPermission && $user->hasPermissionTo($orderPermission)) {
            $counts['canViewOrders'] = true;
            $counts['orders'] = SupportMessage::query()
                ->unreadForSupport()
                ->whereHas('conversation', fn ($query) => $query->whereNotNull('order_id'))
                ->count();
        }

        $livechatPermission = $permissions->get('livechatDashboard');
        if ($livechatPermission && $user->hasPermissionTo($livechatPermission)) {
            $counts['canViewLivechat'] = true;
            $counts['livechat'] = SupportMessage::query()
                ->unreadForSupport()
                ->whereHas('conversation', fn ($query) => $query->whereNull('order_id'))
                ->count();
        }

        return $counts;
    }
}
