<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Paneldeki "Ortamdan seç" penceresi için görsel arama (sayfalı). */
class MediaSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u && ($u->canArea('catalog') || $u->canArea('content')), 403);

        $q = trim((string) $request->query('q', ''));
        $page = $request->query('sayfa');
        $page = is_numeric($page) ? max(1, (int) $page) : 1;
        $per = 40;

        $query = MediaItem::query()->where('mime', 'like', 'image/%');
        if ($folder = $request->query('klasor')) {
            $query->where('folder', $folder);
        }
        if ($q !== '') {
            foreach (preg_split('/\s+/', $q) as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('path', 'like', $like)->orWhere('alt', 'like', $like));
            }
        }
        $rows = $query->orderByDesc('created_at')->orderByDesc('id')
            ->skip(($page - 1) * $per)->take($per + 1)->get(['id', 'path', 'name', 'width', 'height']);

        return response()->json([
            'items' => $rows->take($per)->map(fn (MediaItem $m) => [
                'path' => $m->path, 'url' => $m->url(), 'name' => $m->name ?: basename($m->path),
                'size' => $m->width ? $m->width.'×'.$m->height : null,
            ])->values(),
            'more' => $rows->count() > $per,
        ]);
    }
}
