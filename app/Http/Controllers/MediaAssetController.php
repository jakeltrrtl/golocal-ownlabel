<?php

namespace App\Http\Controllers;

use App\Enums\MediaCategory;
use App\Enums\MediaStatus;
use App\Enums\UserRole;
use App\Models\MediaAsset;
use App\Models\User;
use App\Notifications\MediaAwaitingApproval;
use App\Support\SvgArtwork;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The bank of approved logos and claim icons (vegan, halal, recycling...).
 * Anyone can upload; directors approve before an icon can be used on a brief.
 */
class MediaAssetController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(MediaCategory::class)],
            'status' => ['nullable', Rule::in(['approved', 'pending', 'rejected', 'mine'])],
        ]);

        $status = $filters['status'] ?? 'approved';

        $assets = MediaAsset::query()
            ->with(['uploader', 'company'])
            ->when($status === 'mine', fn (Builder $q) => $q->where('uploaded_by', $user->id))
            ->when($status !== 'mine', fn (Builder $q) => $q->where('status', $status))
            ->when(! $user->isDirector() && $status !== 'approved', fn (Builder $q) => $q->where('uploaded_by', $user->id))
            ->when($filters['category'] ?? null, fn (Builder $q, $category) => $q->where('category', $category))
            ->when(filled($filters['q'] ?? null), fn (Builder $q) => $q->where(fn (Builder $s) => $s
                ->where('name', 'like', '%'.$filters['q'].'%')
                ->orWhere('description', 'like', '%'.$filters['q'].'%')))
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return Inertia::render('media/index', [
            'assets' => $assets->map(fn (MediaAsset $asset) => [
                'id' => $asset->id,
                'name' => $asset->name,
                'category' => $asset->category->value,
                'category_label' => $asset->category->label(),
                'description' => $asset->description,
                'status' => $asset->status->value,
                'mime_type' => $asset->mime_type,
                'url' => $asset->url(),
                'uploader' => $asset->uploader?->name,
                'company' => $asset->company?->name,
                'created_at' => $asset->created_at?->toIso8601String(),
                'can_delete' => $user->isDirector() || ($asset->uploaded_by === $user->id && ! $asset->isApproved()),
            ])->values(),
            'filters' => [...array_filter($filters), 'status' => $status],
            'categories' => MediaCategory::options(),
            'pendingCount' => $user->isDirector() ? MediaAsset::query()->where('status', MediaStatus::Pending)->count() : 0,
            'accept' => collect(explode(',', config('ownlabel.uploads.media_mimes')))->map(fn ($ext) => '.'.$ext)->implode(','),
        ]);
    }

    public function store(Request $request, SvgArtwork $artwork): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(MediaCategory::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'file' => ['required', 'file', 'max:5120', 'mimes:'.config('ownlabel.uploads.media_mimes')],
        ]);

        $file = $request->file('file');
        $isSvg = strtolower($file->getClientOriginalExtension()) === 'svg' || $file->getMimeType() === 'image/svg+xml';

        if ($isSvg) {
            try {
                $clean = $artwork->sanitize((string) file_get_contents($file->getRealPath()));
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['file' => 'That SVG could not be read. Try exporting it again, or upload a PNG.']);
            }

            $path = 'media/'.Str::uuid().'.svg';
            Storage::disk('local')->put($path, $clean);
            $mime = 'image/svg+xml';
            $size = strlen($clean);
        } else {
            $path = $file->store('media', 'local');
            $mime = $file->getMimeType() ?? 'image/png';
            $size = $file->getSize() ?: 0;
        }

        $approved = $user->isDirector();

        $asset = MediaAsset::create([
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['description'] ?? null,
            'disk' => 'local',
            'path' => $path,
            'mime_type' => $mime,
            'size' => $size,
            'status' => $approved ? MediaStatus::Approved : MediaStatus::Pending,
            'uploaded_by' => $user->id,
            'company_id' => $user->company_id,
            'reviewed_by' => $approved ? $user->id : null,
            'reviewed_at' => $approved ? now() : null,
        ]);

        if (! $approved) {
            Notification::send(User::query()->where('role', UserRole::Director)->get(), new MediaAwaitingApproval($asset));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $approved ? 'Added to the approved media library.' : 'Uploaded. A director will review it before it can be used.',
        ]);

        return back();
    }

    public function update(Request $request, MediaAsset $asset): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'category' => ['sometimes', 'required', Rule::enum(MediaCategory::class)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', Rule::enum(MediaStatus::class)],
        ]);

        if (isset($data['status']) && $data['status'] !== $asset->status->value) {
            $data['reviewed_by'] = $request->user()->id;
            $data['reviewed_at'] = now();
        }

        $asset->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => match ($data['status'] ?? null) {
            'approved' => "\"{$asset->name}\" approved.",
            'rejected' => "\"{$asset->name}\" rejected.",
            default => 'Saved.',
        }]);

        return back();
    }

    public function destroy(Request $request, MediaAsset $asset): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isDirector() || ($asset->uploaded_by === $user->id && ! $asset->isApproved()), 403);

        Storage::disk($asset->disk)->delete($asset->path);
        $asset->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Removed from the media library.']);

        return back();
    }

    public function file(Request $request, MediaAsset $asset): HttpResponse
    {
        $user = $request->user();
        abort_unless($asset->isApproved() || $user->isDirector() || $asset->uploaded_by === $user->id, 404);

        return response($asset->contents(), 200, [
            'Content-Type' => $asset->mime_type,
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.Str::slug($asset->name).'.'.(str_contains($asset->mime_type, 'svg') ? 'svg' : pathinfo($asset->path, PATHINFO_EXTENSION)).'"',
        ]);
    }
}
