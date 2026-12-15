@php
    // Fill these in before publishing (keep them the same as lib/screens/privacy_policy_screen.dart in the app).
    $owner = '[app owner name]';
    $contact = '[contact email]';
    $effective = '[effective date]';
    $host = '[hosting provider]';
    $country = '[country]';
    $retention = '[12 months]';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Privacy policy · Kiribati LDS Hymns</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
<main class="doc">
    <h1>Kiribati LDS Hymns — Privacy policy</h1>
    <p><strong>Effective date:</strong> {{ $effective }}</p>
    <p>The Kiribati LDS Hymns app only collects personal information when you choose to send us a message, and we use it only to reply to you.</p>
    <p>This policy covers the Kiribati LDS Hymns app for Android and iOS, run by {{ $owner }} ("we", "us"). It explains what we collect, why, and the choices you have.</p>
    <p>This app is not an official app of The Church of Jesus Christ of Latter-day Saints.</p>

    <h2>Information we collect</h2>
    <p>You can use the app without an account and without giving us any personal information.</p>
    <p>We only collect information when you use <strong>Send a message</strong> in Settings. That form sends us:</p>
    <div class="table-wrap">
        <table style="min-width: 0">
            <thead><tr><th>Information</th><th>Required?</th><th>Why</th></tr></thead>
            <tbody>
            <tr><td>Your message</td><td>Yes</td><td>So we can read your feedback or request</td></tr>
            <tr><td>Your name</td><td>No</td><td>So we know what to call you</td></tr>
            <tr><td>Your email address</td><td>No</td><td>So we can reply to you</td></tr>
            <tr><td>The hymn your message is about</td><td>No</td><td>So we can find the hymn you mean</td></tr>
            <tr><td>Date and time sent</td><td>Added automatically</td><td>So we can sort and answer messages</td></tr>
            </tbody>
        </table>
    </div>
    <p>The app does not collect your location, contacts, photos, or device identifiers. It has no advertising and no tracking. Your favourites and settings stay on your phone and are not sent to us.</p>

    <h2>How we use it</h2>
    <p>We use your message and details only to:</p>
    <ul>
        <li>read your feedback, corrections and hymn requests</li>
        <li>reply to you by email, if you gave us your email address</li>
        <li>fix mistakes and improve the app</li>
    </ul>
    <p>We never use your email address for newsletters, marketing or advertising.</p>

    <h2>Sharing</h2>
    <p>We do not sell, rent or share your information with anyone.</p>
    <p>Only the app's admins can read messages. Messages are stored on our own server, hosted by {{ $host }} in {{ $country }}. We will only disclose information if the law requires us to.</p>

    <h2>Storage, security and how long we keep it</h2>
    <p>Messages are sent over an encrypted connection (HTTPS). Only signed-in admins can open them.</p>
    <p>To block spam, our server briefly uses the internet (IP) address a message comes from. We do not store it with your message.</p>
    <p>We keep messages for up to {{ $retention }}, then delete them. We delete a message sooner if you ask us to.</p>

    <h2>Your choices</h2>
    <ul>
        <li><strong>Don't share it.</strong> Your name and email are optional. You can send a message without them, but we won't be able to reply.</li>
        <li><strong>See or delete it.</strong> Email us at {{ $contact }} to ask what we hold about you, or to have your messages deleted. We will reply within 30 days.</li>
    </ul>

    <h2>Children</h2>
    <p>The hymns can be used by people of all ages. The message form is not meant for children under 13, and we do not knowingly collect their information. If a child has sent us a message with their details, contact us and we will delete it.</p>

    <h2>Changes and contact</h2>
    <p>If we change this policy, we will update it here and change the effective date at the top.</p>
    <p>Questions about your privacy: {{ $owner }}, {{ $contact }}.</p>
</main>
</body>
</html>
