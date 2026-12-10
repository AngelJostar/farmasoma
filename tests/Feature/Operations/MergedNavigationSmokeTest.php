<?php

namespace Tests\Feature\Operations;

use App\Models\Company;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MergedNavigationSmokeTest extends TestCase
{
    use RefreshDatabase;

    private array $checkedScripts = [];

    private array $scriptFailures = [];

    public function test_all_operational_navigation_links_load_without_demo_records(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();

        $company = Company::create(['name' => 'Farmasoma', 'status' => 'active']);
        $user = User::factory()->create(['role' => 'superadmin', 'active' => true]);
        $response = $this->actingAs($user)->get(route('marketing.dashboard', ['company_id' => $company->id]))->assertOk();
        $this->checkRenderedJavaScript($response->getContent(), route('marketing.dashboard'));

        $pending = $this->navigationLinks($response->getContent());
        $this->assertNotEmpty($pending, 'The merged sidebar must expose operational modules.');
        $visited = [];
        $failures = [];

        while ($pending !== []) {
            $url = array_shift($pending);
            if (isset($visited[$url])) {
                continue;
            }
            $visited[$url] = true;
            $this->assertLocalUrl($url);
            $response = $this->get($url);

            // Follow only local redirects, with a finite bound to catch loops.
            for ($redirects = 0; $response->isRedirection() && $redirects < 4; $redirects++) {
                $location = $response->headers->get('Location');
                $this->assertNotEmpty($location, 'Missing redirect target for '.$url);
                $this->assertLocalUrl($location);
                $response = $this->get($location);
            }

            if ($response->status() !== 200) {
                $failures[] = $url.' returned '.$response->status();
                continue;
            }

            $this->checkRenderedJavaScript($response->getContent(), $url);

            // Active modules can expose deeper submenu links; check those too.
            foreach ($this->navigationLinks($response->getContent()) as $link) {
                if (! isset($visited[$link])) {
                    $pending[] = $link;
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
        $this->assertGreaterThan(50, count($visited), 'The crawl must cover all imported menu groups.');
        $this->assertSame([], $this->scriptFailures, implode("\n", $this->scriptFailures));
        if (getenv('SAS_CHECK_RENDERED_JS') === '1') {
            $this->assertNotEmpty($this->checkedScripts, 'Rendered JavaScript must be checked.');
            fwrite(STDERR, sprintf("\nChecked %d local pages and %d unique scripts.\n", count($visited) + 1, count($this->checkedScripts)));
        }
        Http::assertNothingSent();
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    private function navigationLinks(string $html): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $links = [];
        foreach ($xpath->query('//nav[contains(concat(" ", normalize-space(@class), " "), " operations-navigation ")]//a[@href]') as $anchor) {
            $links[] = $anchor->getAttribute('href');
        }
        foreach ($xpath->query('//iframe[@src]') as $frame) {
            $links[] = $frame->getAttribute('src');
        }

        return array_values(array_unique($links));
    }

    private function checkRenderedJavaScript(string $html, string $url): void
    {
        // Optional Node check keeps the PHP suite usable on PHP-only hosts.
        // Run with SAS_CHECK_RENDERED_JS=1 for integration/release validation.
        if (getenv('SAS_CHECK_RENDERED_JS') !== '1') {
            return;
        }

        // Script bodies are HTML raw-text. DOMDocument's HTML4 parser can
        // rewrite JavaScript regexes containing </, so preserve the raw body.
        preg_match_all('~<script\b([^>]*)>(.*?)</script\s*>~is', $html, $scripts, PREG_SET_ORDER);
        foreach ($scripts as $index => $match) {
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML('<script'.$match[1].'></script>', LIBXML_NONET);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $script = $document->getElementsByTagName('script')->item(0);
            $type = strtolower(trim($script->getAttribute('type')));
            if (! in_array($type, ['', 'module', 'text/javascript', 'application/javascript'], true)) {
                continue;
            }
            $description = $url.' script #'.($index + 1);
            $source = $match[2];
            if ($script->hasAttribute('src')) {
                $src = $script->getAttribute('src');
                $this->assertLocalUrl($src);
                $path = public_path(ltrim(rawurldecode(parse_url($src, PHP_URL_PATH)), '/'));
                $this->assertFileExists($path, 'Missing script asset: '.$src);
                $source = file_get_contents($path);
                $description = $src;
            }
            $key = hash('sha256', $type."\n".$source);
            if (isset($this->checkedScripts[$key]) || trim($source) === '') {
                continue;
            }
            $this->checkedScripts[$key] = $description;

            $process = new Process(['node', '--check', '--input-type='.($type === 'module' ? 'module' : 'commonjs')]);
            $process->setInput($source);
            $process->setTimeout(20);
            $process->run();
            if (! $process->isSuccessful()) {
                $this->scriptFailures[] = $description."\n".substr($process->getErrorOutput(), 0, 700);
            }
        }
    }

    private function assertLocalUrl(string $url): void
    {
        $parts = parse_url($url);
        $this->assertIsArray($parts);
        $this->assertSame(parse_url(config('app.url'), PHP_URL_HOST), $parts['host'] ?? parse_url(config('app.url'), PHP_URL_HOST), 'External navigation is forbidden: '.$url);
        $this->assertContains($parts['scheme'] ?? 'http', ['http', 'https'], 'Unsupported navigation URL: '.$url);
    }
}
