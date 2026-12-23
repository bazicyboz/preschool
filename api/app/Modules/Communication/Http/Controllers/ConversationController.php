<?php

namespace App\Modules\Communication\Http\Controllers;

use App\Modules\Communication\Models\Conversation;
use App\Modules\Communication\Models\ConversationParticipant;
use App\Modules\Communication\Models\Message;
use App\Modules\Communication\Services\Audience;
use App\Modules\Communication\Services\Notifier;
use App\Modules\Parent\Services\ParentAccess;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Parent-teacher messaging about one child. A conversation includes the
 * person who starts it, the child's parents (with portal access) and the
 * child's class teachers; only participants can read or write in it.
 */
class ConversationController
{
    public function __construct(private Audience $audience, private Notifier $notifier, private StudentAccess $students, private ParentAccess $parents) {}

    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $conversations = Conversation::query()
            ->whereIn('id', ConversationParticipant::query()->where('user_id', $userId)->select('conversation_id'))
            ->with('student:id,first_name_en,last_name_en,first_name_ar')
            ->orderByDesc('last_message_at')->limit(100)->get();

        $lastRead = ConversationParticipant::query()->where('user_id', $userId)->whereIn('conversation_id', $conversations->pluck('id'))->pluck('last_read_at', 'conversation_id');
        $unread = Message::query()->whereIn('conversation_id', $conversations->pluck('id'))->where('sender_id', '!=', $userId)
            ->get(['conversation_id', 'created_at'])
            ->groupBy('conversation_id')
            ->map(fn ($msgs, $id) => $msgs->filter(fn ($m) => ! $lastRead[$id] || $m->created_at->gt($lastRead[$id]))->count());

        return response()->json(['data' => $conversations->map(fn ($c) => $c->toArray() + ['unread' => $unread[$c->id] ?? 0])]);
    }

    /** POST /conversations {student_id, subject, body} */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $user = $request->user();
        $this->ensureCanTalkAbout($request, $data['student_id']);

        $conversation = DB::transaction(function () use ($data, $user) {
            $conversation = Conversation::query()->create(['student_id' => $data['student_id'], 'subject' => $data['subject'], 'last_message_at' => now()]);
            $people = collect([$user->id])
                ->merge($this->audience->parentsOf($data['student_id']))
                ->merge($this->audience->teachersOfStudent($data['student_id']))
                ->unique();
            foreach ($people as $userId) {
                $conversation->participants()->create(['user_id' => $userId, 'last_read_at' => $userId === $user->id ? now() : null]);
            }
            $conversation->messages()->create(['sender_id' => $user->id, 'body' => $data['body'], 'attachment_ids' => []]);

            return $conversation;
        });

        $this->notifyOthers($conversation, $user->id, $data['subject']);

        return response()->json(['data' => $conversation->load('participants')], 201);
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $participant = $this->participant($request, $conversation);
        $participant->forceFill(['last_read_at' => now()])->save();

        return response()->json(['data' => $conversation->messages()->with('sender:id,first_name,last_name')->get()]);
    }

    public function reply(Request $request, Conversation $conversation): JsonResponse
    {
        $participant = $this->participant($request, $conversation);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $message = DB::transaction(function () use ($conversation, $participant, $data) {
            $message = $conversation->messages()->create(['sender_id' => $participant->user_id, 'body' => $data['body'], 'attachment_ids' => []]);
            $conversation->forceFill(['last_message_at' => now()])->save();
            $participant->forceFill(['last_read_at' => now()])->save();

            return $message;
        });
        $this->notifyOthers($conversation, $participant->user_id, $conversation->subject ?? '');

        return response()->json(['data' => $message], 201);
    }

    private function participant(Request $request, Conversation $conversation): ConversationParticipant
    {
        return ConversationParticipant::query()->where('conversation_id', $conversation->id)->where('user_id', $request->user()->id)->first()
            ?? abort(404);
    }

    private function ensureCanTalkAbout(Request $request, string $studentId): void
    {
        $user = $request->user();
        $asStaff = $user->hasPermission('communication.message.create')
            && $this->students->apply(Student::query()->whereKey($studentId))->exists();
        $asParent = $user->hasPermission('portal.message.create') && $this->parents->childIds($user)->contains($studentId);

        abort_unless($asStaff || $asParent, 404);
    }

    private function notifyOthers(Conversation $conversation, string $senderId, string $subject): void
    {
        $others = $conversation->participants()->where('user_id', '!=', $senderId)->pluck('user_id');
        $this->notifier->send($others, 'message.received', [
            'en' => ['New message: '.$subject, 'You have a new message about your child.'],
            'ar' => ['رسالة جديدة: '.$subject, 'لديك رسالة جديدة بخصوص طفلك.'],
        ], data: ['conversation_id' => $conversation->id]);
    }
}
