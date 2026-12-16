<?php

return [
    'language' => 'Tutorial language',
    'topics' => 'Choose a topic',
    'replay' => 'Replay Tutorial',
    'back' => 'Back to scan',
    'close' => 'Back to topics',
    'step' => 'Step',
    'previous' => 'Previous',
    'next' => 'Next',
    'done' => 'Done',
    'saving' => 'Saving…',
    'error' => 'Could not save your progress. Check your connection and tap Done again.',
    'example' => 'Example screen',
    'urgent' => 'Need urgent help? Hold the red SOS button for 2 seconds while online. Use your phone or radio if you need help immediately or cannot connect.',

    'lessons' => [
        'start' => [
            'title' => 'Getting started',
            'alt' => 'Scan Checkpoint in the guard menu',
            'instructions' => [
                'Sign in with your own account. Change your temporary password when prompted and keep your new password private.',
                'Open the guard menu and tap Scan Checkpoint. Stay online and allow camera and location access when asked.',
                'To review a visit, open My Patrol Logs. Find saved photos in My Evidence. You can reopen Tutorial & Help anytime.',
            ],
        ],
        'rfid' => [
            'title' => 'RFID checkpoint scan',
            'alt' => 'Listening for ESP32 scan on the Scan Checkpoint page',
            'instructions' => [
                'Turn on the reader switch. Wait for the display to show Wi-Fi is connected and RFID is ready.',
                'With Scan Checkpoint open and online, tap your registered card once. Wait for the scan to appear on your phone.',
                'Check your name and the checkpoint. Follow campus instructions for switching the reader off after the scan.',
            ],
        ],
        'selfie' => [
            'title' => 'Area selfie',
            'alt' => 'Take Photo button in Area Selfie',
            'instructions' => [
                'After the scan, tap Take Photo. Turn on your phone’s location and allow camera and GPS access.',
                'Frame your face and the checkpoint area together. Tap Capture area selfie and wait for the GPS stamp.',
                'Check the photo. Tap Retake Photo if it is unclear, or Continue to Checklist if it is ready.',
            ],
        ],
        'checklist' => [
            'title' => 'Patrol checklist',
            'alt' => 'A checked item and an unchecked item in the patrol checklist',
            'instructions' => [
                'Inspect all six items at the checkpoint. Tick each box only after you check that item.',
                'If you find a problem, tap Add Incident Report before submitting the patrol.',
                'Tap Submit Patrol Record when the selfie and checklist are complete. Wait for confirmation and check My Patrol Logs.',
            ],
        ],
        'incident' => [
            'title' => 'Incident reporting',
            'alt' => 'Selecting Safety Hazard sets the priority to Critical',
            'instructions' => [
                'Near a checkpoint, tap Add Incident Report on the checklist. Choose a category and describe what happened.',
                'The category sets Low, Medium or Critical priority. You can raise it if needed. A Safety Hazard is Critical.',
                'Attach 2 or 3 photos and tap Submit Patrol Record. Use Take Photo or attach saved evidence.',
                'Away from a checkpoint? While online, use Take and Save Evidence Photo at the scene. Attach it later with its original time and GPS.',
            ],
        ],
        'sos' => [
            'title' => 'Emergency SOS',
            'alt' => 'Example only. The SOS panel shows the two-second hold button.',
            'instructions' => [
                'In an emergency, hold the real red SOS button for 2 seconds while online. Release early to cancel. Do not test the live button.',
                'SOS sends your name to supervisors and shares your location if available. No RFID scan is required.',
                'Check for supervisor acknowledgment. SOS cannot queue offline. For immediate help or no connection, call or use your radio.',
            ],
        ],
        'offline' => [
            'title' => 'Offline mode',
            'alt' => 'One patrol saved on the phone and waiting for sync',
            'instructions' => [
                'Start online. After scanning, wait for “Ready for offline use” before disconnecting. If unavailable, stay online.',
                'If you lose signal, keep this page open. Finish the selfie, checklist and any incident photos. Tap Save Offline and check the pending count.',
                'Reconnect on the same phone and account. Sync runs automatically, or tap Sync Now. Keep site data until you see “0 pending sync”.',
            ],
        ],
        'trouble' => [
            'title' => 'Troubleshooting',
            'alt' => 'Waiting for connection on the scan screen',
            'instructions' => [
                'No scan? Check your phone’s connection, the reader’s Wi-Fi and your card. Avoid repeated taps.',
                'Camera or GPS blocked? Allow both in the browser’s site settings. Turn on phone location, move to a clearer spot and retry Take Photo.',
                'Still stuck? Keep any unsynced records. Note the checkpoint, time and error message and tell your supervisor.',
            ],
        ],
    ],
];
