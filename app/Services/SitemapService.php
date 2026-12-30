<?php

namespace App\Services;

use App\Models\VertexType;
use Danny50610\LaravelApacheAgeDriver\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use XMLWriter;

class SitemapService
{
    private const CACHE_TTL_SECONDS = 3600;

    /**
     * @var list<string>
     */
    private const STATIC_ROUTE_NAMES = [
        'index',
        'overview',
        'graph.vertex.index',
        'faq',
        'changelog',
    ];

    public function xml(): string
    {
        $graphName = (string) config('cohistograph.app.graph.name');

        return Cache::remember(
            "cohistograph:sitemap:{$graphName}",
            self::CACHE_TTL_SECONDS,
            fn (): string => $this->renderXml($this->buildUrls()),
        );
    }

    /**
     * @return list<string>
     */
    private function buildUrls(): array
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        $urls = [];
        foreach (self::STATIC_ROUTE_NAMES as $routeName) {
            $urls[] = $this->buildUrl($baseUrl, $routeName);
        }

        $labels = VertexType::query()->orderBy('id')->pluck('age_label_name');
        foreach ($labels as $label) {
            foreach ($this->fetchVertexIds((string) $label) as $vertexId) {
                $urls[] = $this->buildUrl($baseUrl, 'graph.vertex.show', ['vertex' => $vertexId]);
            }
        }

        return $urls;
    }

    /**
     * 以 APP_URL 為基準產生網址，避免請求的 Host 被寫入快取。
     *
     * @param  array<string, int>  $parameters
     */
    private function buildUrl(string $baseUrl, string $routeName, array $parameters = []): string
    {
        return rtrim($baseUrl.route($routeName, $parameters, false), '/');
    }

    /**
     * @return list<int>
     */
    private function fetchVertexIds(string $label): array
    {
        $records = DB::connection(config('cohistograph.app.graph.connection-name'))
            ->apacheAgeCypher(config('cohistograph.app.graph.name'), function (Builder $builder) use ($label) {
                return $builder->matchNode('v', $label)
                    ->return('id(v)')
                    ->orderBy('id(v)')
                    ->setAs(['id']);
            })->get();

        $vertexIds = [];
        foreach ($records as $record) {
            $vertexIds[] = (int) $record->id;
        }

        return $vertexIds;
    }

    /**
     * @param  list<string>  $urls
     */
    private function renderXml(array $urls): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('urlset');
        $writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach ($urls as $url) {
            $writer->startElement('url');
            $writer->writeElement('loc', $url);
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }
}
