@php
    // Embed the local artwork so the same template renders on Windows and Linux.
    $artwork = fn (string $file) => 'data:image/'.(str_ends_with($file, '.jpg') ? 'jpeg' : 'png')
        .';base64,'.base64_encode(file_get_contents(public_path('images/pdf-template/'.$file)));
@endphp
<div class="core-values">Excellence | Service | Leadership and Good Governance | Innovation | Social Responsibility | Integrity | Professionalism | Spirituality</div>
<img class="letterhead" src="{{ $artwork('slsu-letterhead.png') }}" alt="Southern Leyte State University">
<div class="campus-meta">
    Bontoc Campus, San Ramon, Bontoc, Southern Leyte<br>
    Email: <a href="mailto:cd_bt@southernleytestateu.edu.ph">cd_bt@southernleytestateu.edu.ph</a><br>
    Website: www.southernleytestateu.edu.ph
</div>
<img class="bagong" src="{{ $artwork('bagong-pilipinas.png') }}" alt="Bagong Pilipinas">
<div class="header-rule"></div>
<div class="footer-rule"></div>
<img class="footer-qs" src="{{ $artwork('qs-rated-good.png') }}" alt="QS Rated Good">
<img class="footer-socotec" src="{{ $artwork('socotec-iso9001.jpg') }}" alt="SOCOTEC ISO 9001">
