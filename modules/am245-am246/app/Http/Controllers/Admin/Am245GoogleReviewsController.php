<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Am245GoogleReviews;
use Illuminate\Http\Request;

final class Am245GoogleReviewsController extends Controller
{
    public function index(Request $request)
    {
        return response()->view('admin.engagement.google-reviews', [
            'google' => Am245GoogleReviews::latest(),
            'googleReviewUrl' => config('am245.google_review_url'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
