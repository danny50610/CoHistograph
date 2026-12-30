<?php

namespace App\Http\Controllers;

use App\Services\SitemapService;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __construct(private SitemapService $sitemapService) {}

    public function index(): Response
    {
        return response($this->sitemapService->xml())
            ->header('Content-Type', 'application/xml; charset=utf-8');
    }
}
