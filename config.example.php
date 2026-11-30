<?php
// Copy to config.private.php beside this file. Keep it private and out of Git.
// Do not overwrite an existing configuration during upgrades.
return [
 'RIVER_BASE_URL'=>'https://www.example.com/river/public',
 // Optional if data/ beside this file is already your existing private storage.
 // 'RIVER_DATA_DIR'=>'/home/your-user/example.com/river/data',
 'RIVER_SMTP_HOST'=>'',
 'RIVER_SMTP_PORT'=>587,
 'RIVER_SMTP_TLS'=>'starttls', // starttls (587) or smtps (465); certificate validation stays enabled.
 'RIVER_SMTP_USER'=>'',
 'RIVER_SMTP_PASSWORD'=>'',
 'RIVER_MAIL_FROM'=>'',
 'RIVER_MAIL_NAME'=>'River Watch',
 // Optional verified official XML URL. Placeholders: {state}, {county}, {start}, {end}.
 // Wrong report formats are rejected. A daily export is not a significant-weather feed.
 'RIVER_COCORAHS_SIGNIFICANT_URL'=>'',
];
