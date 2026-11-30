<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\View\View;

class MarketingController extends Controller
{
    public function landing(): Response
    {
        $path = public_path('landing/index.html');

        abort_unless(is_file($path), 404);

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    public function privacy(): View
    {
        return view('pages.marketing.privacy', [
            'title' => 'Privacy Policy',
        ]);
    }

    public function terms(): View
    {
        return view('pages.marketing.terms', [
            'title' => 'Terms of Service',
        ]);
    }
}
