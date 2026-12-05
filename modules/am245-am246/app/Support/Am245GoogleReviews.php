<?php
namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Live, read-only Google Business Profile reviews. The results are rendered
 * to an authenticated Admin response and are never written to ERP tables.
 * Never assume a Google reviewer is a particular Job Card customer.
 */
final class Am245GoogleReviews
{
    public static function latest(): array
    {
        $settings = [
            'account' => config('am245.google_reviews_account_id'),
            'location' => config('am245.google_reviews_location_id'),
            'client_id' => config('am245.google_reviews_client_id'),
            'client_secret' => config('am245.google_reviews_client_secret'),
            'refresh_token' => config('am245.google_reviews_refresh_token'),
        ];
        foreach ($settings as $value) {
            if (!is_string($value) || trim($value) === '') {
                return self::unavailable('Google Business Profile API has not been connected to this ERP.');
            }
        }
        if (!ctype_digit($settings['account']) || !ctype_digit($settings['location'])) {
            return self::unavailable('Google Business Profile location settings are invalid.');
        }

        try {
            $auth = Http::asForm()->acceptJson()->timeout(8)->post(
                'https://oauth2.googleapis.com/token',
                [
                    'client_id' => $settings['client_id'],
                    'client_secret' => $settings['client_secret'],
                    'refresh_token' => $settings['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]
            );
            $token = $auth->successful() ? $auth->json('access_token') : null;
            if (!is_string($token) || $token === '') {
                return self::unavailable('Google OAuth connection failed; check API access and credentials.');
            }

            // Fixed Google API origin + strictly numeric IDs to avoid SSRF.
            $url = 'https://mybusiness.googleapis.com/v4/accounts/'
                .$settings['account'].'/locations/'.$settings['location'].'/reviews';
            $response = Http::withToken($token)->acceptJson()->timeout(10)->get($url, [
                'pageSize' => 30,
                'orderBy' => 'updateTime desc',
            ]);
            if (!$response->successful()) {
                return self::unavailable('Google Reviews API cannot read this verified location. Check permissions.');
            }
            $items = $response->json('reviews', []);
            if (!is_array($items)) $items = [];
            $ratings = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];
            $reviews = [];
            foreach (array_slice($items, 0, 30) as $item) {
                if (!is_array($item)) continue;
                $reviewer = is_array($item['reviewer'] ?? null) ? $item['reviewer'] : [];
                $reviews[] = [
                    'name' => ($reviewer['isAnonymous'] ?? false) ? 'Anonymous'
                        : mb_substr((string) ($reviewer['displayName'] ?? 'Google reviewer'), 0, 160),
                    'rating' => $ratings[(string)($item['starRating'] ?? '')] ?? null,
                    'comment' => mb_substr((string)($item['comment'] ?? ''), 0, 4096),
                    'updated' => mb_substr((string)($item['updateTime'] ?? ''), 0, 60),
                ];
            }
            return [
                'connected' => true,
                'message' => null,
                'reviews' => $reviews,
                'average' => $response->json('averageRating'),
                'total' => (int) $response->json('totalReviewCount', 0),
                'more' => is_string($response->json('nextPageToken'))
                    && $response->json('nextPageToken') !== '',
            ];
        } catch (\Throwable $e) {
            // No OAuth secrets, tokens or Google response bodies in logs.
            return self::unavailable('Google Reviews are temporarily unavailable.');
        }
    }

    private static function unavailable(string $message): array
    {
        return ['connected' => false, 'message' => $message, 'reviews' => [],
            'average' => null, 'total' => null, 'more' => false];
    }
}
