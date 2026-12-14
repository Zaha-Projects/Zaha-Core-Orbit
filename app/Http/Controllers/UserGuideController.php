<?php

namespace App\Http\Controllers;

use App\Services\Guides\GuideLibrary;

/**
 * In-app user guides: the guide list, a guide's chapter list, one chapter per page, and the guide images.
 */
class UserGuideController extends Controller
{
    public function __construct(private GuideLibrary $library)
    {
    }

    public function index()
    {
        $guides = collect($this->library->guides())->map(fn (array $guide): array => $guide + ['count' => count($guide['chapters'])]);

        return view('pages.guides.index', compact('guides'));
    }

    public function show(string $guide)
    {
        $meta = $this->library->guide($guide);
        $chapters = $this->library->chapters($guide);

        return view('pages.guides.show', compact('meta', 'chapters'));
    }

    public function chapter(string $guide, string $chapter)
    {
        $meta = $this->library->guide($guide);
        $page = $this->library->chapter($guide, $chapter);

        return view('pages.guides.chapter', compact('meta', 'page'));
    }

    public function image(string $guide, string $path)
    {
        $file = $this->library->image($guide, $path);
        abort_unless($file, 404);

        return response()->file($file, ['Cache-Control' => 'private, max-age=86400']);
    }
}
