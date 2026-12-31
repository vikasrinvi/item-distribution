<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Photo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PhotoController extends Controller
{
    public function show(Request $request, Photo $photo)
    {
        $o = $photo->owner();
        abort_unless($o && Storage::disk('local')->exists($photo->path), 404);
        abort_unless(Photo::maySee($request->user(), $photo->owner_type, $o), 403);

        return Storage::disk('local')->response($photo->path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=604800']);
    }

    public function store(Request $request, string $type, int $id)
    {
        $o = (Photo::TYPES[$type] ?? abort(404))::findOrFail($id);
        abort_unless(Photo::mayChange($request->user(), $type, $o), 403);
        Photo::check($request);
        $n = Photo::keep($request, $o);
        $n && ActivityLog::record('photo added', $o, ['new' => ['photos' => "+$n"]]);

        return back()->with($n ? 'done' : 'error', $n ? __('Photo added.') : __('Choose a photo first.'));
    }

    public function destroy(Request $request, Photo $photo)
    {
        $o = $photo->owner() ?? abort(404);
        abort_unless(Photo::mayChange($request->user(), $photo->owner_type, $o), 403);
        $photo->remove();
        ActivityLog::record('photo removed', $o, ['new' => ['photos' => '-1']]);

        return back()->with('done', __('Photo removed.'));
    }
}
