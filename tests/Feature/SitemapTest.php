<?php

namespace Tests\Feature;

use App\Models\VertexType;
use Danny50610\LaravelApacheAgeDriver\Query\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use DatabaseTransactions;

    private const BASE_URL = 'https://example.com';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => self::BASE_URL]);
    }

    public function test_sitemap_returns_xml_with_public_pages(): void
    {
        $content = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=utf-8')
            ->assertDontSee('<lastmod>', false)
            ->assertDontSee('<priority>', false)
            ->assertDontSee('<changefreq>', false)
            ->getContent();

        $xml = new SimpleXMLElement((string) $content);
        $this->assertSame('urlset', $xml->getName());
        $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getNamespaces()[''] ?? null);

        $this->assertSame([
            self::BASE_URL,
            self::BASE_URL.'/overview',
            self::BASE_URL.'/graph/vertex',
            self::BASE_URL.'/faq',
            self::BASE_URL.'/changelog',
        ], array_slice($this->parseUrls((string) $content), 0, 5));
    }

    public function test_sitemap_includes_vertices_of_each_vertex_type(): void
    {
        $firstType = VertexType::factory()->create();
        $secondType = VertexType::factory()->create();
        VertexType::factory()->create();

        $firstId = $this->createAgeVertex($firstType->age_label_name);
        $secondId = $this->createAgeVertex($firstType->age_label_name);
        $thirdId = $this->createAgeVertex($secondType->age_label_name);

        $urls = $this->fetchUrls();

        $this->assertSame([
            $this->vertexUrl($firstId),
            $this->vertexUrl($secondId),
            $this->vertexUrl($thirdId),
        ], array_slice($urls, -3));
    }

    public function test_sitemap_excludes_vertices_without_vertex_type(): void
    {
        $orphanId = $this->createAgeVertex('orphan_'.fake()->unique()->lexify('????????'));

        $this->assertNotContains($this->vertexUrl($orphanId), $this->fetchUrls());
    }

    public function test_sitemap_only_contains_public_canonical_urls(): void
    {
        $vertexType = VertexType::factory()->create();
        $this->createAgeVertex($vertexType->age_label_name);

        foreach ($this->fetchUrls() as $url) {
            $this->assertMatchesRegularExpression(
                '#^https://example\.com(/(overview|faq|changelog|graph/vertex(/\d+)?))?$#',
                $url,
            );
        }
    }

    public function test_sitemap_uses_app_url_regardless_of_request_host(): void
    {
        config(['app.url' => self::BASE_URL.'/']);

        $content = $this->get('http://untrusted.test/sitemap.xml')->assertOk()->getContent();
        $urls = $this->parseUrls((string) $content);

        $this->assertSame(self::BASE_URL, $urls[0]);
        $this->assertContains(self::BASE_URL.'/overview', $urls);
        $this->assertStringNotContainsString('untrusted.test', (string) $content);
    }

    public function test_sitemap_is_cached_for_one_hour(): void
    {
        $vertexType = VertexType::factory()->create();
        $cachedUrls = $this->fetchUrls();

        $newUrl = $this->vertexUrl($this->createAgeVertex($vertexType->age_label_name));

        $this->travel(59)->minutes();
        $this->assertSame($cachedUrls, $this->fetchUrls());

        $this->travel(2)->minutes();
        $this->assertContains($newUrl, $this->fetchUrls());
    }

    /**
     * @return list<string>
     */
    private function fetchUrls(): array
    {
        return $this->parseUrls((string) $this->get(route('sitemap'))->assertOk()->getContent());
    }

    /**
     * @return list<string>
     */
    private function parseUrls(string $content): array
    {
        $urls = [];
        foreach ((new SimpleXMLElement($content))->url as $url) {
            $urls[] = (string) $url->loc;
        }

        return $urls;
    }

    private function vertexUrl(int $vertexId): string
    {
        return self::BASE_URL."/graph/vertex/{$vertexId}";
    }

    private function createAgeVertex(string $label): int
    {
        $result = DB::connection(config('cohistograph.app.graph.connection-name'))
            ->apacheAgeCypher(config('cohistograph.app.graph.name'), function (Builder $builder) use ($label) {
                return $builder->createNode('v', $label)->return('v');
            })
            ->first();

        return (int) $result->v->id;
    }
}
