<?php

namespace App\Http\Controllers;

use App\Services\Analytics;
use Illuminate\Http\Request;

/** Reçoit les clics suivis côté navigateur (WhatsApp, téléphone, e-mail, bannières). */
class TrackController extends Controller
{
    private const ALLOWED = ['whatsapp_click', 'phone_click', 'email_click', 'banner_click', 'social_click'];

    public function store(Request $request)
    {
        $data = $request->validate([
            'type'  => ['required', 'in:' . implode(',', self::ALLOWED)],
            'label' => ['nullable', 'string', 'max:80'],
            'path'  => ['nullable', 'string', 'max:255'],
        ]);

        Analytics::record($data['type'], [
            'path' => $data['path'] ?? null,
            'meta' => array_filter(['label' => $data['label'] ?? null]),
        ]);

        return response()->noContent();
    }
}
