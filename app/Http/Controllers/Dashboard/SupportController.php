<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\TicketAction;
use App\Http\Controllers\Controller;
use App\Models\UserSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class SupportController extends Controller
{
    public function list(Request $request)
    {
        $user = auth()->user();

        $query = UserSupport::query();

        if (!$user->isAdmin()) {
            $query->where('user_id', $user->id);
        }

        // Username search
        if ($request->filled('username')) {
            $search = $request->username;
            $query->whereHas('user', function ($q) use ($search) {
                $q->whereRaw("CONCAT(name, ' ', surname) LIKE ?", ["%{$search}%"]);
            });
        }

        $items = $query->orderBy('updated_at', 'desc')->paginate(20)->withQueryString();

        return view('panel.support.list', compact('items'));
    }

    public function newTicket()
    {
        return view('panel.support.new');
    }

    public function newTicketSend(Request $request): void
    {
        if (! $user = Auth::user()) {
            return;
        }

        $support = $user->supportRequests()->create([
            'ticket_id' => Str::upper(Str::random(10)),
            'priority'  => $request->priority,
            'category'  => $request->category,
            'subject'   => $request->subject,
            'username'  => $request->username,
            'password'  => $request->password,
        ]);

        TicketAction::ticket($support)
            ->fromUser()
            ->new($request->message)
            ->send();
    }

    public function viewTicket($ticket_id)
    {
        $ticket = UserSupport::where('ticket_id', $ticket_id)->firstOrFail();

        if ($ticket->user_id == Auth::id() or Auth::user()->isAdmin()) {
            return view('panel.support.view', compact('ticket'));
        } else {
            return back()->with(['message' => __('Unauthorized'), 'type' => 'error']);
        }
    }

    public function viewTicketSendMessage(Request $request): void
    {
        if (! $user = Auth::user()) {
            return;
        }

        TicketAction::ticket($request->input('ticket_id'))
            ->fromAdminIfTrue($user->isAdmin())
            ->answer($request->input('message'))
            ->send();
    }
}
