<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    private function mine(Request $request): Builder
    {
        return NotificationLog::query()
            ->where('user_id', $request->user()->id)
            ->where('channel', 'in_app');
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->mine($request)->with('payment:id,reference')->orderByDesc('id');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        return NotificationResource::collection($query->paginate($filters['per_page'] ?? 20))
            ->additional(['unread_count' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    public function markRead(Request $request, NotificationLog $notification): NotificationResource
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 404);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return new NotificationResource($notification->load('payment:id,reference'));
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = $this->mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['marked' => $count]]);
    }
}
