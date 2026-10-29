<?php

namespace Database\Seeders\Demo;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Downloads the demo's photos once into storage/app/demo-cache: real place photos from Wikimedia
 * Commons (credits written next to them) and stock portraits from randomuser.me.
 */
final class DemoPhotos
{
    private string $root;

    /** @var array<string, array<string, string>> */
    private array $credits = [];

    public function __construct()
    {
        $this->root = storage_path('app/demo-cache');
        File::ensureDirectoryExists("{$this->root}/places");
        File::ensureDirectoryExists("{$this->root}/people");
        $file = "{$this->root}/credits.json";
        $this->credits = File::exists($file) ? json_decode(File::get($file), true) : [];
    }

    /**
     * Up to $count landscape photos for a Commons search, as JPEG bytes.
     *
     * @return list<string>
     */
    public function place(string $key, string|array $query, int $count = 4): array
    {
        $dir = "{$this->root}/places/{$key}";
        if (! File::isDirectory($dir) || count(File::files($dir)) === 0) {
            File::ensureDirectoryExists($dir);
            $this->download($dir, $key, $query, $count);
        }

        return array_values(array_map(fn ($f) => File::get($f->getPathname()), File::files($dir)));
    }

    public function portrait(string $gender, int $n): ?string
    {
        $set = $gender === 'female' ? 'women' : 'men';
        $file = "{$this->root}/people/{$set}-{$n}.jpg";
        if (! File::exists($file)) {
            $response = Http::timeout(20)->retry(2, 500)->get("https://randomuser.me/api/portraits/{$set}/{$n}.jpg");
            if (! $response->successful()) {
                return null;
            }
            File::put($file, $response->body());
        }

        return File::get($file);
    }

    public function saveCredits(): void
    {
        File::put("{$this->root}/credits.json", json_encode($this->credits, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param string|list<string> $query a Commons search, or exact file titles (hand-picked, kept in that order) */
    private function download(string $dir, string $key, string|array $query, int $count): void
    {
        $picked = is_array($query);
        $this->credits = array_filter($this->credits, fn ($k) => ! str_starts_with($k, "{$key}/"), ARRAY_FILTER_USE_KEY);
        $params = $picked
            ? ['titles' => implode('|', array_map(fn ($t) => "File:{$t}", $query))]
            : ['generator' => 'search', 'gsrnamespace' => 6, 'gsrsearch' => "{$query} filetype:bitmap", 'gsrlimit' => 25];
        $response = Http::timeout(30)->retry(3, 3000)
            ->withHeaders(['User-Agent' => 'NemchiwDemoSeed/1.0 (local demo data)'])
            ->get('https://commons.wikimedia.org/w/api.php', [
                'action' => 'query', 'format' => 'json', 'prop' => 'imageinfo', 'iiprop' => 'url|size|mime|extmetadata', 'iiurlwidth' => 1600,
                ...$params,
            ]);
        $pages = collect($response->json('query.pages') ?? []);
        $pages = $picked
            ? $pages->sortBy(fn ($p) => array_search(substr($p['title'], 5), $query, true))
            : $pages->sortBy('index');
        $saved = 0;
        foreach ($pages as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if ($info === null || $info['mime'] !== 'image/jpeg' || $info['width'] < ($picked ? 900 : 1200) || (! $picked && $info['width'] < $info['height'])) {
                continue;
            }
            usleep(500_000);
            $image = Http::timeout(60)->withHeaders(['User-Agent' => 'NemchiwDemoSeed/1.0 (local demo data)'])->get($info['thumburl'] ?? $info['url']);
            if (! $image->successful()) {
                continue;
            }
            $saved++;
            File::put("{$dir}/{$saved}.jpg", $image->body());
            $meta = $info['extmetadata'] ?? [];
            $this->credits["{$key}/{$saved}.jpg"] = [
                'title' => $page['title'],
                'source' => $info['descriptionurl'] ?? '',
                'author' => trim(strip_tags($meta['Artist']['value'] ?? '')),
                'licence' => $meta['LicenseShortName']['value'] ?? '',
            ];
            if ($saved >= $count) {
                break;
            }
        }
    }
}
