<?php

return [
    'language' => 'Pinulongan sa giya',
    'topics' => 'Pagpili og hilisgutan',
    'replay' => 'Usba ang tutorial',
    'back' => 'Balik sa scan',
    'close' => 'Balik sa mga hilisgutan',
    'step' => 'Lakang',
    'previous' => 'Balik',
    'next' => 'Sunod',
    'done' => 'Human na',
    'saving' => 'Gisave…',
    'error' => 'Wala ma-save ang imong progreso. Susiha ang koneksyon ug pislita pag-usab ang Human na.',
    'example' => 'Pananglitan sa screen',
    'urgent' => 'Nagkinahanglan og tabang? Samtang online, pislita ang pulang SOS sulod sa 2 ka segundo. Kon kinahanglan dayon og tabang o walay koneksyon, gamita ang telepono o radyo.',

    'lessons' => [
        'start' => [
            'title' => 'Pagsugod sa patrol',
            'alt' => 'Scan Checkpoint sa menu sa guwardiya',
            'instructions' => [
                'Gamita ang imong kaugalingong account. Ilisi ang temporaryong password kon hangyoon ka ug ayaw ipahibalo sa uban ang bag-ong password.',
                'Ablihi ang menu ug pilia ang Scan Checkpoint. Pabiling online ug tugoti ang paggamit sa camera ug lokasyon kon pangayoon.',
                'Tan-awa ang mga patrol sa My Patrol Logs ug ang mga litrato sa My Evidence. Mahimo nimong balikan ang Tutorial & Help bisan kanus-a.',
            ],
        ],
        'rfid' => [
            'title' => 'Pag-scan sa RFID',
            'alt' => 'Listening for ESP32 scan sa Scan Checkpoint',
            'instructions' => [
                'I-on ang switch sa reader. Hulata nga makita sa screen nga konektado na sa Wi-Fi ug andam na ang RFID.',
                'Samtang online ug abli ang Scan Checkpoint, i-tap ang rehistradong card kausa lang. Hulata nga makita ang scan sa telepono.',
                'Susiha kon sakto ba ang imong ngalan ug ang checkpoint. Sunda ang sugo sa eskwelahan sa pagpalong sa reader human sa scan.',
            ],
        ],
        'selfie' => [
            'title' => 'Selfie sa lugar',
            'alt' => 'Buton nga Take Photo sa Area Selfie',
            'instructions' => [
                'Human sa scan, pislita ang Take Photo. I-on ang lokasyon sa telepono ug tugoti ang paggamit sa camera ug GPS.',
                'Ipakita ang imong nawong ug ang checkpoint sa usa ka litrato. Pislita ang Capture area selfie ug hulata ang GPS stamp.',
                'Kon hanap ang litrato, pilia ang Retake Photo. Kon klaro, pilia ang Continue to Checklist.',
            ],
        ],
        'checklist' => [
            'title' => 'Checklist sa patrol',
            'alt' => 'Mga item nga may tsek ug walay tsek sa checklist',
            'instructions' => [
                'Susiha ang unom ka item sa checkpoint. Butangi lang og tsek ang matag kahon human nimo kini masusi.',
                'Kon adunay problema, pislita ang Add Incident Report sa dili pa isumite ang patrol.',
                'Kon kompleto na ang selfie ug checklist, pislita ang Submit Patrol Record. Hulata ang kumpirmasyon ug tan-awa ang My Patrol Logs.',
            ],
        ],
        'incident' => [
            'title' => 'Pagreport sa insidente',
            'alt' => 'Critical dayon ang priority sa Safety Hazard',
            'instructions' => [
                'Kon duol sa checkpoint, pilia ang Add Incident Report sa checklist. Pilia ang kategorya ug isulat ang nahitabo.',
                'Ang kategorya maoy magtakda sa priority nga Low, Medium o Critical. Mahimo nimo kining ipataas kon gikinahanglan. Critical ang Safety Hazard.',
                'Paglakip og 2 o 3 ka litrato gamit ang Take Photo o ang natipig nga ebidensya. Pislita ang Submit Patrol Record.',
                'Kon layo sa checkpoint ug online ka, gamita ang Take & Save Evidence Photo sa lugar sa insidente. Ilakip kini unya uban sa orihinal nga oras ug GPS.',
            ],
        ],
        'sos' => [
            'title' => 'SOS sa emerhensiya',
            'alt' => 'Pananglitan lang sa SOS nga pisliton sulod sa duha ka segundo',
            'instructions' => [
                'Sa emerhensiya, samtang online, pislita ang tinuod nga pulang SOS sulod sa 2 ka segundo. Buhii og sayo aron makanselar. Ayaw kini sulayi kon walay emerhensiya.',
                'Ipadala ang imong ngalan sa mga supervisor ug ang lokasyon kon makuha kini. Dili kinahanglan og RFID scan.',
                'Tan-awa kon gitubag na sa supervisor ang alerto. Dili matipig ang SOS kon offline. Kon kinahanglan dayon og tabang o walay koneksyon, tawag o pagradyo.',
            ],
        ],
        'offline' => [
            'title' => 'Kon offline',
            'alt' => 'Usa ka patrol ang natipig sa telepono ug naghulat sa sync',
            'instructions' => [
                'Sugdi samtang online. Human sa scan, hulata ang “Ready for offline use” sa dili pa mag-offline. Kon wala kini, pabiling online.',
                'Kon mawala ang signal, ayaw biya sa panid. Kompletoha ang selfie, checklist ug mga litrato sa insidente kon aduna. Pislita ang Save Offline ug susiha ang gidaghanon sa pending.',
                'Pag-online pag-usab gamit ang samang telepono ug account. Awtomatiko ang sync o pislita ang Sync Now. Ayaw papasa ang site data hangtod makita ang “0 pending sync”.',
            ],
        ],
        'trouble' => [
            'title' => 'Pagsulbad sa problema',
            'alt' => 'Waiting for connection sa scan screen',
            'instructions' => [
                'Walay scan? Susiha ang koneksyon sa telepono, Wi-Fi sa reader ug imong RFID card. Ayaw sigeg tap.',
                'Dili mogana ang camera o GPS? Tugoti ang duha sa site settings sa browser. I-on ang lokasyon, adto sa lugar nga mas klaro ang signal ug sulayi pag-usab ang Take Photo.',
                'Kon wala gihapon masulbad, ayaw papasa ang wala pa ma-sync. Isulat ang checkpoint, oras ug mensahe sa error ug pahibaloa ang supervisor.',
            ],
        ],
    ],
];
