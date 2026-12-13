<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class PublicController
{
    public function contact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['nullable', 'size:0'],
        ]);
        unset($validated['website']);
        $id = (string) str()->uuid();
        try {
            DB::table('contact_messages')->insert([...$validated, 'id' => $id, 'status' => 'new', 'created_at' => now(), 'updated_at' => now()]);
        } catch (QueryException $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'The contact service is temporarily unavailable.', 'code' => 'CONTACT_SERVICE_UNAVAILABLE'], 503);
        }
        return response()->json(['success' => true, 'message' => 'Your message has been received.', 'data' => ['reference' => $id]], 201);
    }
}
