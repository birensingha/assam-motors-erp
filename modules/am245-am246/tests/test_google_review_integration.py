#!/usr/bin/env python3
"""AM245 Google Review code checks without live Google/API data."""
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]
read = lambda name: (ROOT / name).read_text()
config = read("config/am245.php")
compose = read("app/Support/AmJobCardFeedbackInvite.php")
source = read("app/Support/Am245GoogleReviews.php")
controller = read("app/Http/Controllers/Admin/Am245GoogleReviewsController.php")
route = read("feedback-only-routes.php")
admin = read("resources/views/admin/engagement/index.blade.php")
public = read("resources/views/admin/engagement/public-feedback.blade.php")
google_page = read("resources/views/admin/engagement/google-reviews.blade.php")
invite_controller = read("app/Http/Controllers/Admin/AmFeedbackInvitationController.php")
link = "https://g.page/r/CSUdSCxd1GDTEBM/review"
assert link in config
assert link in compose, "Explicit review URL host verification required"
assert "'verified_single_company_scope' => false" in config
assert "'verified_whatsapp_consent_source' => null" in config
assert "AM245_GBP_REFRESH_TOKEN" in config
assert "AM245_GBP_CLIENT_SECRET" in config
assert "config('am245.google_review_url')" in invite_controller
assert "'service_finished'" in invite_controller
assert "'messaging_permitted'" in invite_controller
assert "Google review" in compose and "private service feedback" in compose
assert "reviewer" in source
assert "->post(" in source and "oauth2.googleapis.com/token" in source
assert "mybusiness.googleapis.com/v4/accounts/" in source
assert "ctype_digit(" in source
assert "->get($url," in source
assert "DB::" not in source and "Schema::" not in source
assert "config('am245.google_reviews_client_secret')" in source
assert "array_slice($items, 0, 30)" in source
assert "'can:manage-customer-engagement'" in route
assert "'google-reviews'" in route
assert "Am245GoogleReviewsController::class" in route
assert "route('am.customer-engagement.google-reviews')" in admin
assert "route('am.customer-engagement.index')" in google_page
assert "Google Reviews connection pending" in google_page
assert "{{ $review['comment']" in google_page, "Review content must be HTML escaped by Blade"
assert "href=\"{{ config('am245.google_review_url') }}\"" in public
assert "    @if($submitted)" in public
assert public.index("Write an honest Google Review") < public.index("@if($submitted)"), "No rating-based Google review gating"
assert "->header('Cache-Control', 'private, no-store')" in controller
assert "No Google review text is written to ERP tables" in google_page
print("AM245 Google review link & optional read-only ERP display checks PASSED")
