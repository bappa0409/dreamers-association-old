<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'platform' => 'required|in:android,ios',
        ]);

        // A token belongs to one physical device; if it was previously
        // registered under a different account (shared/reset device),
        // move it rather than leaving a stale duplicate.
        DeviceToken::where('token', $data['token'])
            ->where('user_id', '!=', $request->user()->id)
            ->delete();

        DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform']],
        );

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request)
    {
        $request->validate(['token' => 'required|string']);

        $request->user()->deviceTokens()->where('token', $request->token)->delete();

        return response()->json(['success' => true]);
    }
}