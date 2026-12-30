<?php

namespace App\Http\Controllers;

use App\Enums\NotificationCategory;
use App\Support\NotificationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;

// Spec 15. Every query is scoped to the signed-in user, so another user's notification is a 404.
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(['all', 'unread'])],
            'category' => ['nullable', Rule::enum(NotificationCategory::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $user = $request->user();

        $page = $user->notifications()
            ->when(($data['filter'] ?? null) === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($data['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->reorder()->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20))->withQueryString();

        $presenter = new NotificationPresenter($user, $page->items());

        return response()->json([
            'data' => array_map($presenter->present(...), $page->items()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['count' => $request->user()->unreadNotifications()->count()]]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        /** @var DatabaseNotification $notification */
        $notification = $user->notifications()->whereKey($id)->firstOrFail();
        // Spec 15.11: a second read keeps the first read time.
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return response()->json(['data' => (new NotificationPresenter($user, [$notification]))->present($notification)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $data = $request->validate(['category' => ['nullable', Rule::enum(NotificationCategory::class)]]);

        $marked = $request->user()->unreadNotifications()
            ->when($data['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->update(['read_at' => now()]);

        return response()->json(['data' => ['marked' => $marked]]);
    }
}
