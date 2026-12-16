<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Series;
use App\Services\Series\SeriesModeration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSeriesModerationController extends Controller
{
    public function __construct(private SeriesModeration $moderation) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'publication_status' => ['nullable', 'in:draft,pending_moderation,published,rejected'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 15);
        $status = (string) ($validated['publication_status'] ?? Series::PUBLICATION_PENDING_MODERATION);

        $series = Series::query()
            ->where('publication_status', $status)
            ->with('user')
            ->withCount('photos')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return response()->json($series);
    }

    public function publish(Request $request, Series $series): JsonResponse
    {
        $this->ensureAdmin($request);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->moderation->decideSeries($series, $request->user()->id, true, $data['reason'] ?? null);

        return response()->json(['data' => $series->fresh()->loadCount('photos')->load('tags')]);
    }

    public function reject(Request $request, Series $series): JsonResponse
    {
        $this->ensureAdmin($request);
        $this->moderation->decideSeries($series, $request->user()->id, false);

        return response()->json(['data' => $series->fresh()]);
    }

    public function reviewPhoto(Request $request, Series $series, int $photo): JsonResponse
    {
        $this->ensureAdmin($request);
        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $this->moderation->decidePhoto($series, $photo, $request->user()->id, $data['status']);

        return response()->json(['data' => $series->fresh()]);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()?->hasAnyRole(['super_admin', 'moderator']), 403);
    }
}
