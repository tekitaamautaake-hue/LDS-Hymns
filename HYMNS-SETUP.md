# Kiribati LDS Hymns — server setup

This Laravel project is the admin website and the API the phone app syncs from.

## Run it on your Mac

From this folder in Terminal, once:

```bash
php artisan migrate          # creates the hymn tables
php artisan storage:link     # lets uploaded sheets, hymn audio, and practice parts be played
php artisan hymns:make-admin # creates your admin login
```

Then, each time you want to use it:

```bash
php artisan serve
```

Open http://localhost:8000 and sign in. Press Ctrl + C to stop.

To generate a draft title and verses from a sheet, add a Gemini API key to `.env` as `GEMINI_API_KEY=...`. On the hymn form, select a PDF or sheet image and choose **Generate title and verses from selected sheet**. Review and edit the transcription before saving. The selected file is sent to Google's Gemini API for processing.

Hymn audio and practice-part uploads are limited to 6 MB per file. PHP must allow `upload_max_filesize=6M` and `post_max_size=8M`; update the active PHP configuration and restart the server if uploads fail. Practice-part recordings are managed from each hymn's **Practice parts** tab.

On that tab, upload a `.xml` or `.musicxml` score (up to 5 MB), or ask Gemini to transcribe one of the hymn's existing sheet pages. AI scores are drafts: play and review them before saving. On the ward practice page, uploaded hymn and practice-part recordings remain playable in the practice controls; notation playback uses AlphaTab's synthesizer and highlights the active notes. To synchronize lyrics with a recording, choose the recording, play it, and tap **Mark line start** as each line begins; save after marking every line. Changing hymn lyrics or recordings clears saved timings. Run `npm run build` when deploying so the notation renderer's fonts and soundfont are copied into `public`.

To check everything still works after changes: `php artisan test`.

Optional: copy the app's sample hymns into the database as drafts:

```bash
php artisan hymns:import ~/AndroidStudioProjects/kiribati_lds_hymns/assets/hymns.json
```

Add `--publish` to publish them straight away.

## Addresses

| What | Address |
| --- | --- |
| Admin website | `/admin/hymns` (sign in at `/login`) |
| Privacy policy for the app stores | `/privacy` |
| App sync | `GET /api/v1/catalog?since=<time>` |
| App "Send a message" | `POST /api/v1/messages` |

In the Flutter app, set `apiBaseUrl` in `lib/config.dart` to `https://<your server>/api/v1`.

## Before going live on your Linux server

- Fill in the bracketed parts at the top of `resources/views/privacy.blade.php`.
- In `.env`: `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL=https://<your domain>` (sheet-music links use this).
- Use HTTPS. The app and the privacy policy both rely on it.
- Run `php artisan migrate --force`, `php artisan storage:link`, and `php artisan optimize`.
- Back up the database and `storage/app/public` (sheet music, hymn audio, and practice-part recordings).
