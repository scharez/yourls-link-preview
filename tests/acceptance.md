# Manual tests

Use YOURLS 1.10.6 with detailed logging enabled. Check the click count and detail log separately. Use fresh keywords for cache-sensitive checks and record the platform, agent and result for each test.

| Check | Expected result |
|---|---|
| Share a fresh short URL in Discord before activation | Record the click and log baseline without clicking the message link |
| Activate and open previews for three existing links and one new link | Four unchecked overrides, including the row inserted by AJAX |
| Share a fresh link with the override off | Same click behavior as the initial baseline |
| Enable a custom `/google` card and issue a GET with `Discordbot/2.0` | HTTP 200 without Location, custom Open Graph and X tags, no counter change or new log entry |
| Open `/google` with a browser using an uncached GET | Core redirect to the original review URL with its full query, one click and one detail entry |
| Toggle, edit, save, reopen and cancel the dialog | One card throughout, persisted draft on reopen, canceled edits discarded and no YOURLS clicks |
| Type before a delayed metadata request finishes | The late response preserves entered values |
| Open the same preview in two admin sessions and save different edits | The second session asks you to reopen the preview and preserves the first save |
| Enter an HTTPS URL for a page with no image | Image feedback appears and saving an enabled override is rejected |
| Disable the override, rename the keyword inline, then reopen | Original card is shown and the saved draft follows the new keyword |
| Change the long URL and then change it back | Override stays off until explicitly saved again |
| Delete a link and recreate it with the same keyword | No old card or draft |
| Deactivate, reactivate, then remove the plugin | Plugin only serves custom cards while active, with Core URLs and statistics intact |
| Alternate a browser and known crawler through the same reverse proxy | Each receives its intended response |

For server-side retrieval, exercise a public redirect chain, a destination with no metadata and a public image. Confirm that the configured short-link host and non-public destinations produce a placeholder and that no images are loaded directly from remote URLs by the admin browser.

During reactivation testing, keep in mind that a link recreated with the same keyword and destination within the same timestamp second while the plugin is inactive can retain the earlier draft.

On WhatsApp, Discord, Facebook and X, share an enabled link with a fresh keyword. Record the displayed card and count before clicking, then test clicking separately. For a Google review link, verify the company and review dialog without submitting a review. Capture the admin dialog and a real platform card before publishing a release, and record the tested versions in the README.
