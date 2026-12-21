<?php

namespace App\Http\Controllers\Api;

use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Chat\StoreConversationRequest;
use App\Http\Requests\Api\Chat\StoreMessageRequest;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ChatController extends Controller
{
    /**
     * Start a new conversation or return an existing one between client and photographer.
     */
    public function storeConversation(StoreConversationRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $bookingId = isset($validated['booking_id']) ? (int) $validated['booking_id'] : null;

        if ($bookingId !== null) {
            $booking = Booking::with('photographerProfile')->find($bookingId);

            if (! $booking->isAccessibleBy($user)) {
                return $this->errorResponse('Anda tidak memiliki akses ke booking ini.', 403);
            }

            $clientId = $booking->client_id;
            $photographerId = $booking->photographerProfile->user_id;

            if (isset($validated['client_id']) && (int) $validated['client_id'] !== $clientId) {
                return $this->errorResponse('client_id tidak sesuai dengan data booking.', 422);
            }

            if (isset($validated['photographer_id']) && (int) $validated['photographer_id'] !== $photographerId) {
                return $this->errorResponse('photographer_id tidak sesuai dengan data booking.', 422);
            }
        } else {
            if ($user->role === 'client') {
                $clientId = $user->id;
                $photographerId = isset($validated['photographer_id']) ? (int) $validated['photographer_id'] : null;
            } elseif ($user->role === 'photographer') {
                $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;
                $photographerId = $user->id;
            } else {
                $clientId = isset($validated['client_id']) ? (int) $validated['client_id'] : null;
                $photographerId = isset($validated['photographer_id']) ? (int) $validated['photographer_id'] : null;
            }

            if ($clientId === null || $photographerId === null) {
                return $this->errorResponse('client_id dan photographer_id wajib ditentukan.', 422);
            }

            $clientUser = User::whereKey($clientId)->where('role', 'client')->where('is_active', true)->first();
            $photographerUser = User::whereKey($photographerId)->where('role', 'photographer')->where('is_active', true)->first();

            if (! $clientUser || ! $photographerUser) {
                return $this->errorResponse('Peserta percakapan client atau photographer tidak valid atau tidak aktif.', 422);
            }
        }

        $conversationQuery = Conversation::query()
            ->where('client_id', $clientId)
            ->where('photographer_id', $photographerId);

        if ($bookingId !== null) {
            $conversationQuery->where('booking_id', $bookingId);
        } else {
            $conversationQuery->whereNull('booking_id');
        }

        $conversation = $conversationQuery->first();
        $created = false;

        if (! $conversation) {
            $conversation = Conversation::create([
                'booking_id' => $bookingId,
                'client_id' => $clientId,
                'photographer_id' => $photographerId,
            ]);
            $created = true;
        }

        $conversation->load([
            'client:id,name,avatar_url',
            'photographer:id,name,avatar_url',
            'booking:id,booking_code,status',
            'latestMessage.sender:id,name,avatar_url',
        ]);

        return $this->successResponse(
            $conversation,
            $created ? 'Percakapan berhasil dibuat' : 'Percakapan berhasil diambil',
            $created ? 201 : 200
        );
    }

    /**
     * List conversations for the authenticated user with latest message and unread count.
     */
    public function indexConversations(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $conversations = Conversation::query()
            ->where(function (Builder $q) use ($user): void {
                $q->where('client_id', $user->id)
                    ->orWhere('photographer_id', $user->id);
            })
            ->with([
                'client:id,name,avatar_url',
                'photographer:id,name,avatar_url',
                'booking:id,booking_code,status',
                'latestMessage.sender:id,name,avatar_url',
            ])
            ->withCount([
                'messages as unread_count' => fn (Builder $q) => $q
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $user->id),
            ])
            ->orderByRaw('COALESCE(last_message_at, updated_at) DESC')
            ->paginate((int) ($validated['per_page'] ?? 15));

        return $this->paginatedResponse($conversations, 'Daftar percakapan berhasil diambil');
    }

    /**
     * List messages inside a conversation, supporting incremental after_id polling and read receipts.
     */
    public function indexMessages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        if (! $conversation->hasParticipant($user)) {
            return $this->errorResponse('Anda bukan peserta percakapan ini.', 403);
        }

        $validated = $request->validate([
            'after_id' => ['nullable', 'integer', 'min:0'],
            'mark_as_read' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $markAsRead = $request->boolean('mark_as_read', true);
        if ($markAsRead) {
            Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        if (isset($validated['after_id'])) {
            $messages = Message::query()
                ->where('conversation_id', $conversation->id)
                ->where('id', '>', (int) $validated['after_id'])
                ->with('sender:id,name,avatar_url')
                ->orderBy('id')
                ->get();

            return $this->successResponse($messages, 'Pesan baru berhasil diambil', 200);
        }

        $messages = Message::query()
            ->where('conversation_id', $conversation->id)
            ->with('sender:id,name,avatar_url')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 30));

        return $this->paginatedResponse($messages, 'Daftar pesan berhasil diambil');
    }

    /**
     * Send a new text or image attachment message inside a conversation.
     */
    public function storeMessage(StoreMessageRequest $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        if (! $conversation->hasParticipant($user)) {
            return $this->errorResponse('Anda bukan peserta percakapan ini.', 403);
        }

        $validated = $request->validated();
        $attachmentUrl = null;

        if ($request->hasFile('attachment')) {
            $path = $request->file('attachment')->store("chat/{$conversation->id}", 'public');
            $attachmentUrl = Storage::disk('public')->url($path);
        }

        $message = DB::transaction(function () use ($conversation, $user, $validated, $attachmentUrl): Message {
            $created = Message::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $user->id,
                'body' => $validated['body'] ?? null,
                'attachment_url' => $attachmentUrl,
            ]);

            $conversation->update([
                'last_message_at' => now(),
            ]);

            return $created->load('sender:id,name,avatar_url');
        });

        try {
            broadcast(new MessageSent($message))->toOthers();
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $this->successResponse($message, 'Pesan berhasil dikirim', 201);
    }
}
