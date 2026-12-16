@font-face {
    font-family: "Poppins";
    font-style: normal;
    font-weight: 400;
    src: url("{{ 'file://'.str_replace('\\', '/', public_path('fonts/poppins-regular.ttf')) }}") format("truetype");
}

@font-face {
    font-family: "Calibri";
    font-style: normal;
    font-weight: 400;
    src: url("{{ 'file://'.str_replace('\\', '/', storage_path('fonts/calibri_normal_9a5a9d05ec04a6ad109cf6dc929a5838.ttf')) }}") format("truetype");
}

@font-face {
    font-family: "Calibri";
    font-style: normal;
    font-weight: 700;
    src: url("{{ 'file://'.str_replace('\\', '/', storage_path('fonts/calibri_bold_606836eb88dfcf370258af3515c0027b.ttf')) }}") format("truetype");
}

.core-values {
    font-family: "Poppins", "Calibri", "DejaVu Sans", sans-serif;
    font-size: 7pt;
    font-weight: 400;
    left: 34pt;
    letter-spacing: -0.01em;
    line-height: 1;
    position: absolute;
    text-align: center;
    top: 116pt;
    white-space: nowrap;
    width: 544pt;
    z-index: 1;
}

.letterhead {
    height: 90pt;
    left: 133pt;
    position: absolute;
    top: 22pt;
    width: 260pt;
    z-index: 1;
}

.campus-meta {
    font-family: "Poppins", "Calibri", "DejaVu Sans", sans-serif;
    font-size: 6.3pt;
    left: 208pt;
    line-height: 1.15;
    position: absolute;
    top: 78pt;
    width: 230pt;
    z-index: 2;
}

.campus-meta a {
    color: #003f9f;
    text-decoration: underline;
}

.bagong {
    height: 62.4pt;
    left: 400pt;
    position: absolute;
    top: 31pt;
    width: 59.8pt;
    z-index: 1;
}

.header-rule {
    border-top: 1pt solid #111111;
    left: 52pt;
    position: absolute;
    top: 129pt;
    width: 508pt;
    z-index: 1;
}

.footer-rule {
    border-top: 1pt solid #111111;
    bottom: 102pt;
    left: 52pt;
    position: absolute;
    width: 508pt;
    z-index: 1;
}

.footer-qs {
    bottom: 28pt;
    height: 62pt;
    left: 341pt;
    position: absolute;
    width: 62pt;
    z-index: 1;
}

.footer-socotec {
    bottom: 29pt;
    height: 60pt;
    left: 429pt;
    position: absolute;
    width: 107pt;
    z-index: 1;
}

.report-title {
    font-size: 11pt;
    font-weight: 700;
    left: 0;
    position: absolute;
    text-align: center;
    top: 143pt;
    width: 595.28pt;
    z-index: 1;
}

.report-subtitle {
    font-size: 11pt;
    font-weight: 400;
    left: 0;
    position: absolute;
    text-align: center;
    top: 158pt;
    width: 595.28pt;
    z-index: 1;
}
