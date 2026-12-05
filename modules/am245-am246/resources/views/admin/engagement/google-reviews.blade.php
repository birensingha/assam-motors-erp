<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive"><title>Google Reviews | Assam Motors</title>
<style>
body{font-family:system-ui,Arial,sans-serif;background:#f3f6fa;color:#162642;margin:0;padding:25px}
main{max-width:900px;margin:auto}article{background:#fff;border:1px solid #dce4ec;border-radius:12px;padding:18px;margin:12px 0}
a{color:#075e9b}p{line-height:1.5}small{color:#536279}.stars{font-weight:bold;color:#925d00}
</style></head><body><main>
<p><a href="{{ route('am.customer-engagement.index') }}">Back to Customer Feedback</a></p>
<h1>Assam Motors — Google Reviews</h1>
<p><a href="{{ $googleReviewUrl }}" target="_blank" rel="noopener noreferrer">Open official Google Review page</a></p>
<p><small>Reviews here come directly from the verified Google Business Profile API. They are not automatically matched to ERP customers or Job Cards. No Google review text is written to ERP tables.</small></p>
@if(!$google['connected'])
  <article role="status"><strong>Google Reviews connection pending</strong>
    <p>{{ $google['message'] }}</p>
    <p><small>The public Google Review link above works independently; importing Google reviews into this Admin view requires approved Business Profile API access and server-side OAuth setup.</small></p>
  </article>
@else
  <article><strong>{{ number_format((int)$google['total']) }} Google Reviews</strong>
  @if(is_numeric($google['average'])) · Average {{ number_format((float)$google['average'], 1) }} / 5 @endif
  <p><small>Showing up to 30 most recently updated reviews, read live from Google.</small></p></article>
  @forelse($google['reviews'] as $review)
    <article>
      <strong>{{ $review['name'] }}</strong>
      @if($review['rating'] !== null)<span class="stars">{{ $review['rating'] }} / 5 ★</span>@endif
      <p>{{ $review['comment'] !== '' ? $review['comment'] : 'Rating only (no comment)' }}</p>
      <small>{{ $review['updated'] }}</small>
    </article>
  @empty <article>There are no reviews in the current API response.</article>
  @endforelse
  @if($google['more'])<p><small>More reviews are available on Google; only the newest 30 are displayed here.</small></p>@endif
@endif
</main></body></html>
