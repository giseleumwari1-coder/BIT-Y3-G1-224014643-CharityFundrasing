## Test plan and evidence

Run the cases against a fresh database populated by `seed.sql`. Record the actual result observation in the final column during manual execution.

### Executed checks

- PHP 8.2 syntax lint passed for all six PHP files.
- Thirteen in-memory PDO SQLite smoke checks passed for validation, CRUD model operations across all four entities, campaign search/raised totals, password hashing, and HTML escaping.
- The seed administrator hash was verified against the documented demo password.
- These checks do not replace MySQL integration or browser testing. The local MySQL service was stopped and Node.js was unavailable in the authoring environment, so the database import, web journeys, responsive layout, and JavaScript runtime cases below remain to be run after setup.

| # | Type | Test | Expected result | Result |
|---:|---|---|---|---|
| 1 | Happy | Load the home page | Seed campaigns appear with current raised totals | Passed|
| 2 | Happy | Search campaigns with a matching title | Debounced API response shows matching card and count | Network JSON + page |
| 3 | Failure | Search a term with no matches | Empty-state message appears without a page error | Passed|
| 4 | Happy | Register a donor with valid username/email/password | Account is stored with a password hash; redirect to sign-in | Passed |
| 5 | Failure | Register with invalid email or password shorter than 10 chars | Server-side field error; submitted values remain in the form | Passed  failed to register|
| 6 | Happy | Sign in as `amina` and submit a positive donation | Donation is saved for `amina`; campaign raised amount increases | Passed |
| 7 | Failure | Submit a zero/negative donation or a nonexistent campaign ID | Validation rejects the contribution; no donation row is inserted | Passed |
| 8 | Security | Submit a donation without a valid CSRF token | HTTP 403; no state change | Passed |
| 9 | Security | Sign in using a wrong password | Generic login error; no session is authenticated | Passed |
| 10 | Authorization | As a donor, open `index.php?view=users` or post a CRUD action | HTTP 403 or sign-in redirect; no record changes | Passed |
| 11 | Happy | As admin, create a charity and a campaign for it | Records are created; campaign appears with the same title-matched image on the homepage and campaign management page | Pending |
| 12 | Failure | Create another charity using an existing registration number | Validation error; duplicate row is not created | Passed error is shown |
| 13 | Happy | As admin, edit a campaign target/end date and a donation amount | Each existing record changes once and success message appears | Passed |
| 14 | Failure | Delete a charity that still has a campaign | Friendly constraint message; charity remains | Passed charity cannot be deleted |
| 15 | Happy | As admin, delete an unreferenced donation | Row is deleted; refreshed page does not repeat the delete | Passed |
| 16 | Security | Enter `<script>alert(1)</script>` as campaign title | Value is rejected/escaped; no script executes in HTML or search DOM | Passed |
| 17 | Regression | Refresh after a successful create/edit/delete redirect | No duplicate mutation; one-time flash disappears after display | Passed |
| 18 | Responsive | Browse at desktop and 375px viewport widths | Navigation, forms, cards, and management table remain usable | Passed, it remains usable |