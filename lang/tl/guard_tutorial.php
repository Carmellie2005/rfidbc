<?php

return [
    'language' => 'Wika ng gabay',
    'topics' => 'Pumili ng paksa',
    'replay' => 'Ulitin ang tutorial',
    'back' => 'Bumalik sa scan',
    'close' => 'Bumalik sa mga paksa',
    'step' => 'Hakbang',
    'previous' => 'Bumalik',
    'next' => 'Susunod',
    'done' => 'Tapos na',
    'saving' => 'Sine-save…',
    'error' => 'Hindi na-save ang iyong progreso. Tingnan ang koneksyon at pindutin ulit ang Tapos na.',
    'example' => 'Halimbawa ng screen',
    'urgent' => 'Kailangan ng tulong? Habang online, pindutin nang 2 segundo ang pulang SOS. Kung kailangan agad ng tulong o walang koneksyon, gumamit ng telepono o radyo.',

    'lessons' => [
        'start' => [
            'title' => 'Simulan ang patrol',
            'alt' => 'Scan Checkpoint sa menu ng guwardiya',
            'instructions' => [
                'Gamitin ang sarili mong account. Palitan ang pansamantalang password kapag hiniling at huwag ibahagi ang bago mong password.',
                'Buksan ang menu at piliin ang Scan Checkpoint. Manatiling online at payagan ang camera at lokasyon kapag hiniling.',
                'Tingnan ang mga patrol sa My Patrol Logs at ang mga naka-save na larawan sa My Evidence. Puwede mong balikan ang Tutorial & Help anumang oras.',
            ],
        ],
        'rfid' => [
            'title' => 'Pag-scan ng RFID',
            'alt' => 'Listening for ESP32 scan sa Scan Checkpoint',
            'instructions' => [
                'I-on ang switch ng reader. Hintayin sa screen na konektado na sa Wi-Fi at handa na ang RFID.',
                'Habang online at bukas ang Scan Checkpoint, i-tap nang isang beses ang rehistradong card. Hintaying lumabas ang scan sa telepono.',
                'Tiyaking tama ang pangalan mo at ang checkpoint. Sundin ang bilin ng paaralan sa pagpatay ng reader pagkatapos mag-scan.',
            ],
        ],
        'selfie' => [
            'title' => 'Selfie sa lugar',
            'alt' => 'Pindutang Take Photo sa Area Selfie',
            'instructions' => [
                'Pagkatapos mag-scan, pindutin ang Take Photo. I-on ang lokasyon ng telepono at payagan ang camera at GPS.',
                'Isama ang mukha mo at ang checkpoint sa larawan. Pindutin ang Capture area selfie at hintayin ang GPS stamp.',
                'Kung malabo ang larawan, piliin ang Retake Photo. Kung malinaw, piliin ang Continue to Checklist.',
            ],
        ],
        'checklist' => [
            'title' => 'Checklist sa patrol',
            'alt' => 'Mga item na may tsek at walang tsek sa checklist',
            'instructions' => [
                'Suriin ang anim na item sa checkpoint. Lagyan lang ng tsek ang bawat kahon pagkatapos itong suriin.',
                'Kung may problema, pindutin ang Add Incident Report bago isumite ang patrol.',
                'Kapag kumpleto na ang selfie at checklist, pindutin ang Submit Patrol Record. Hintayin ang kumpirmasyon at tingnan ang My Patrol Logs.',
            ],
        ],
        'incident' => [
            'title' => 'Pag-ulat ng insidente',
            'alt' => 'Awtomatikong Critical ang priority ng Safety Hazard',
            'instructions' => [
                'Kung malapit sa checkpoint, piliin ang Add Incident Report sa checklist. Piliin ang kategorya at ilarawan ang nangyari.',
                'Batay sa kategorya ang priority na Low, Medium o Critical. Puwede itong itaas kung kailangan. Critical ang Safety Hazard.',
                'Maglakip ng 2 o 3 larawan gamit ang Take Photo o naka-save na ebidensya. Pindutin ang Submit Patrol Record.',
                'Kung malayo sa checkpoint at online ka, gamitin ang Take & Save Evidence Photo sa lugar ng insidente. Puwede itong ilakip mamaya kasama ang oras at GPS.',
            ],
        ],
        'sos' => [
            'title' => 'SOS sa emergency',
            'alt' => 'Halimbawa lang ng SOS na pipindutin nang dalawang segundo',
            'instructions' => [
                'Sa emergency, habang online, pindutin nang 2 segundo ang totoong pulang SOS. Bitawan nang maaga para magkansela. Huwag itong pindutin para lang subukan.',
                'Ipapadala ang pangalan mo sa mga supervisor at ang lokasyon kung makukuha ito. Hindi kailangan ng RFID scan.',
                'Tingnan kung kinilala na ng supervisor ang alerto. Hindi naiipon ang SOS kapag offline. Kung kailangan agad ng tulong o walang koneksyon, tumawag o magradyo.',
            ],
        ],
        'offline' => [
            'title' => 'Kapag offline',
            'alt' => 'Isang patrol ang naka-save sa telepono at naghihintay ng sync',
            'instructions' => [
                'Magsimula habang online. Pagkatapos mag-scan, hintayin ang “Ready for offline use” bago mag-offline. Kung wala ito, manatiling online.',
                'Kung mawalan ng signal, huwag umalis sa pahina. Kumpletuhin ang selfie, checklist at mga larawan ng insidente kung mayroon. Pindutin ang Save Offline at tingnan ang bilang ng pending.',
                'Mag-online muli sa parehong telepono at account. Awtomatiko ang sync o pindutin ang Sync Now. Huwag burahin ang site data hanggang sa makita ang “0 pending sync”.',
            ],
        ],
        'trouble' => [
            'title' => 'Paglutas ng problema',
            'alt' => 'Waiting for connection sa scan screen',
            'instructions' => [
                'Walang scan? Tingnan ang koneksyon ng telepono, Wi-Fi ng reader at RFID card mo. Huwag paulit-ulit na mag-tap.',
                'Ayaw gumana ng camera o GPS? Payagan ang dalawa sa site settings ng browser. I-on ang lokasyon, pumunta sa lugar na mas maayos ang signal at subukan ulit ang Take Photo.',
                'Kung may problema pa rin, huwag burahin ang hindi pa na-sync. Itala ang checkpoint, oras at mensahe ng error at ipaalam sa supervisor.',
            ],
        ],
    ],
];
