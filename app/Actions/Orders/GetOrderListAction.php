<?php
namespace App\Actions\Orders;

use App\Models\Order;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

class GetOrderListAction
{
    public function execute(Request $request)
    {
        $perPage = min((int) $request->input('per_page', 10), 100);

        $search = $request->input('search');
        $sort = $request->input('sort', 'updated_at');
        $direction = $request->input('direction', 'desc');
        $status = $request->input('status', 'all');

        $allowedSorts = [
            'uuid',
            'name',
            'email',
            'phone',
            'total_price',
            'updated_at',
            'unread_messages',
        ];

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'updated_at';
        }

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'desc';
        }

        $chatPermission = Permission::query()
            ->where('name', 'canGetAllOrderChat')
            ->first();
        $canViewOrderChats = $chatPermission
            && $request->user()?->hasPermissionTo($chatPermission);
        if ($sort === 'unread_messages' && ! $canViewOrderChats) {
            $sort = 'updated_at';
        }

        $orders = Order::query()
            ->select([
                'uuid',
                'total_price',
                'name',
                'email',
                'phone',
                'updated_at',
                'status',
            ]);

        if ($canViewOrderChats) {
            $orders->withCount('unreadCustomerChatMessages');
        } else {
            $orders->selectRaw('0 as unread_customer_chat_messages_count');
        }

        $orders = $orders
            ->when($status !== 'all', function ($query) use ($status) {
                $query->where('status', $status);
            })
            ->when($search, function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            });

        if ($sort === 'unread_messages') {
            $orders->orderBy('unread_customer_chat_messages_count', $direction)
                ->orderByDesc('updated_at');
        } else {
            $orders->orderBy($sort, $direction);
        }

        $orderList = $orders->paginate($perPage)->withQueryString();

        return [
            'orderList' => $orderList,
            'canViewOrderChats' => (bool) $canViewOrderChats,
            'filters' => [
                'search' => $search,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
                'status' => $status,
            ],
        ];
    }
}
