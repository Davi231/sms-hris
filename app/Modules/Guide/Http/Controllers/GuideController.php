<?php

namespace App\Modules\Guide\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Guide\GuideCatalog;
use Illuminate\Http\Request;

class GuideController extends Controller
{
    public function __construct(private readonly GuideCatalog $catalog) {}

    public function index(Request $request)
    {
        $portal = $this->portal($request);
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $topics = $this->catalog->search($this->catalog->visible($portal), $term);

        return view('guide::index', ['portal' => $portal, 'prefix' => $this->prefix($portal), 'term' => $term, 'groups' => collect($topics)->groupBy('group', preserveKeys: true)]);
    }

    public function show(Request $request)
    {
        $portal = $this->portal($request);
        $topics = $this->catalog->visible($portal);
        $key = (string) $request->route('topic');
        abort_unless(isset($topics[$key]), 404); // topik di luar akses diperlakukan sama dengan yang tidak ada

        $keys = array_keys($topics);
        $at = array_search($key, $keys, true);
        $neighbour = fn (int $i) => isset($keys[$i]) ? ['key' => $keys[$i], 'title' => $topics[$keys[$i]]['text']['title']] : null;

        return view('guide::show', ['portal' => $portal, 'prefix' => $this->prefix($portal), 'topic' => $topics[$key], 'previous' => $neighbour($at - 1), 'next' => $neighbour($at + 1)]);
    }

    private function portal(Request $request): string
    {
        return (string) $request->route('portal');
    }

    private function prefix(string $portal): string
    {
        return $portal === 'management' ? 'guide.' : "guide.{$portal}.";
    }
}
