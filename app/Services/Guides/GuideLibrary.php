<?php

namespace App\Services\Guides;

use League\CommonMark\GithubFlavoredMarkdownConverter;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reads the user guides (config/guides.php) from their Markdown chapters and renders one chapter at a time:
 * chapter and cross-guide links point at the in-app chapter pages, images at the guide image route,
 * tables and images get the site's styles, and each "## " section gets an id for the in-page contents.
 */
class GuideLibrary
{
    /** @return array<string, array{key: string, path: string, icon: string, chapters: array<int, string>}> */
    public function guides(): array
    {
        $guides = [];
        foreach (config('guides.guides', []) as $key => $guide) {
            $chapters = $guide['chapters'] ?? $this->chaptersFromJson($guide['path']);
            $chapters = array_values(array_filter($chapters, fn (string $file): bool => is_file($this->absolute($guide['path'], $file))));
            if ($chapters !== []) {
                $guides[$key] = ['key' => $key, 'path' => $guide['path'], 'icon' => $guide['icon'], 'chapters' => $chapters];
            }
        }

        return $guides;
    }

    public function guide(string $key): array
    {
        $guide = $this->guides()[$key] ?? null;
        if (! $guide) {
            throw new NotFoundHttpException();
        }

        return $guide;
    }

    /** Chapter list for the guide's contents page: slug, title and a one-line summary. */
    public function chapters(string $key): array
    {
        $guide = $this->guide($key);

        return array_map(function (string $file) use ($guide): array {
            $markdown = file_get_contents($this->absolute($guide['path'], $file));

            return ['slug' => $this->slug($file), 'title' => $this->title($markdown, $file), 'summary' => $this->summary($markdown)];
        }, $guide['chapters']);
    }

    /** @return array{title: string, html: string, sections: array<int, array{id: string, title: string}>, previous: ?array, next: ?array, number: int, total: int} */
    public function chapter(string $key, string $slug): array
    {
        $guide = $this->guide($key);
        $files = $guide['chapters'];
        $index = array_search($slug.'.md', $files, true);
        if ($index === false) {
            throw new NotFoundHttpException();
        }

        $markdown = file_get_contents($this->absolute($guide['path'], $files[$index]));
        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'allow', 'allow_unsafe_links' => false]);
        $html = (string) $converter->convert($markdown);

        $html = $this->rewriteLinks($html, $key);
        [$html, $sections] = $this->sections($html);
        $html = $this->decorate($html);

        $neighbour = function (int $i) use ($files, $guide): ?array {
            if (! isset($files[$i])) {
                return null;
            }

            return ['slug' => $this->slug($files[$i]), 'title' => $this->title(file_get_contents($this->absolute($guide['path'], $files[$i])), $files[$i])];
        };

        return [
            'title' => $this->title($markdown, $files[$index]),
            'html' => $html,
            'sections' => $sections,
            'previous' => $neighbour($index - 1),
            'next' => $neighbour($index + 1),
            'number' => $index + 1,
            'total' => count($files),
        ];
    }

    /** Absolute path of an image inside the guide's images folder, or null. */
    public function image(string $key, string $path): ?string
    {
        $guide = $this->guide($key);
        $root = realpath(base_path($guide['path'].'/images'));
        $file = realpath(base_path($guide['path'].'/images/'.$path));
        if (! $root || ! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            return null;
        }

        return in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'], true) ? $file : null;
    }

    private function chaptersFromJson(string $path): array
    {
        $json = base_path($path.'/tools/guide.json');
        $data = is_file($json) ? json_decode((string) file_get_contents($json), true) : null;

        return is_array($data['chapters'] ?? null) ? $data['chapters'] : [];
    }

    private function absolute(string $path, string $file): string
    {
        return base_path($path.'/'.$file);
    }

    private function slug(string $file): string
    {
        return preg_replace('/\.md$/', '', $file);
    }

    private function title(string $markdown, string $file): string
    {
        return preg_match('/^#\s+(.+)$/m', $markdown, $m) ? trim($m[1]) : $this->slug($file);
    }

    /** The first prose paragraph (not a link line, list, table or image); otherwise the chapter's section titles. */
    private function summary(string $markdown): string
    {
        foreach (preg_split('/\R\R+/', $markdown) as $block) {
            $block = trim($block);
            if ($block === '' || preg_match('/^(#|<|!\[|\[|\||```|-\s|\*|\d+\.\s|>|↩)/u', $block)) {
                continue;
            }
            $text = preg_replace(['/\[([^\]]*)\]\([^)]*\)/u', '/[*`]/u', '/\s+/u'], ['$1', '', ' '], $block);

            return \Illuminate\Support\Str::limit(trim($text), 180);
        }

        preg_match_all('/^##\s+(.+)$/mu', $markdown, $m);

        return \Illuminate\Support\Str::limit(implode('، ', array_map('trim', $m[1])), 180);
    }

    private function rewriteLinks(string $html, string $key): string
    {
        $byPath = collect($this->guides())->mapWithKeys(fn (array $g): array => [basename($g['path']) => $g])->all();

        return preg_replace_callback('/\b(href|src)="([^"]*)"/u', function (array $m) use ($key, $byPath): string {
            [$all, $attribute, $url] = $m;
            if ($url === '' || $url[0] === '#' || preg_match('#^(https?:|mailto:)#i', $url)) {
                return $all;
            }
            if ($attribute === 'src' && str_starts_with($url, 'images/')) {
                return 'src="'.e(route('guides.image', [$key, substr($url, 7)])).'"';
            }
            if (preg_match('#^(?:\.\./([\w-]+)/)?([\w-]+)\.md(\#[\w-]+)?$#u', $url, $link)) {
                $target = $link[1] !== '' ? ($byPath[$link[1]] ?? null) : $this->guide($key);
                if ($target && in_array($link[2].'.md', $target['chapters'], true)) {
                    return 'href="'.e(route('guides.chapter', [$target['key'], $link[2]])).($link[3] ?? '').'"';
                }
            }

            // A file outside the guides (deployment notes and the like) is not served here.
            return 'data-guide-external="'.e($url).'"';
        }, $html);
    }

    /** Gives every h2 an id (keeping an explicit anchor placed just before it) and returns the contents list. */
    private function sections(string $html): array
    {
        $sections = [];
        $html = preg_replace_callback('/<h2>(.*?)<\/h2>/su', function (array $m) use (&$sections): string {
            $id = 'section-'.(count($sections) + 1);
            $sections[] = ['id' => $id, 'title' => trim(html_entity_decode(strip_tags($m[1])))];

            return '<h2 id="'.$id.'">'.$m[1].'</h2>';
        }, $html);

        return [$html, $sections];
    }

    private function decorate(string $html): string
    {
        // The page has its own back button: drop the Markdown's "↩ back to the index" line.
        $html = preg_replace('/<p><a href="[^"]*\/index">↩[^<]*<\/a><\/p>\s*/u', '', $html);
        $html = preg_replace('/<table>/u', '<div class="table-responsive"><table class="table table-bordered table-sm align-middle">', $html);
        $html = str_replace('</table>', '</table></div>', $html);
        $html = preg_replace('/<img src="([^"]*)" alt="([^"]*)" \/>/u', '<a href="$1" target="_blank" rel="noopener" class="guide-figure"><img src="$1" alt="$2" class="img-fluid" loading="lazy"></a>', $html);
        $html = preg_replace('/<pre><code class="language-mermaid">(.*?)<\/code><\/pre>/su', '<div class="mermaid">$1</div>', $html);

        return $html;
    }
}
