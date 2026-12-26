<?php

namespace App\Http\Controllers\Api\App\Driver\Contact;

use App\Models\User;
use App\Models\Contact;
use App\Filter\ContactFilter;
use App\Http\Controllers\Controller;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Http\Resources\Api\General\ContactResource;
use App\Http\Requests\Api\General\Contact\ContactRequest;
use App\Http\Resources\Api\General\SimpleContactResource;
use App\Http\Requests\Api\General\Contact\ContactReplyRequest;

class ContactController extends Controller
{
    public function index(ContactFilter $filter)
    {
        $contacts = Contact::filter($filter)->where('user_id', auth('api')->id())
            ->latest()
            ->paginate(15);
        SimpleContactResource::wrap('contacts');
        return json(SimpleContactResource::collection($contacts)->response()->getData(true), trans('Retrieved successfully'), 'success', 200);
    }

    public function show($id)
    {
        $contacts = Contact::with('replies')->findOrFail($id);
        // $contacts->update(['read_at' => now()]);
        return json(ContactResource::make($contacts),trans('Retrieved successfully'),'success',200);
    }

    public function store(ContactRequest $request)
    {
        $contact = Contact::create($request->validated() + ['user_id' => auth('api')->id()]);
        return json(null, trans('Your message has been sent successfully'), 'success', 200);
    }

    public function reply(ContactReplyRequest $request)
    {
        $contact = Contact::findOrFail($request->contact_id);
        try {
            $reply = $contact->replies()->create($request->safe()->only('reply') + ['sender_id' => auth('api')->id()]);
            $contact->update(['read_at' => now()]);
            // if ($contact->user) {
            //     Notification::send($contact->user, new GeneralNotification(NotificationMessages::reply($reply)));
            // }
            return json(null,trans('Sent successfully'),'success',200);
        } catch (\Exception $e) {
             return json(null,trans('Please try again later'),'fail',422);
        }
    }

    public function destroy($id)
    {
        $contact = Contact::findOrFail($id);
        $contact->delete();
        return json(null,trans('Deleted successfully'),'success',200);
    }
}
