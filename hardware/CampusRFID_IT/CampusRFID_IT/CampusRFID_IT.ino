#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <SPI.h>
#include <MFRC522.h>
#include <ArduinoJson.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <time.h>

#include <Preferences.h>
#include <WebServer.h>
#include <DNSServer.h>

// ======================================================
// WIFI NETWORKS
// ======================================================

const char* WIFI_SSID = "BITS 01";

// Optional fallback networks for pilot testing.
// Leave blank if not available. Open WiFi must not require a captive portal/login page.
const char* OPEN_WIFI_SSID = "SLSU BC Students' Wifi";
const char* BACKUP_WIFI_SSID = "SystemWi-Fi";
const char* BACKUP_WIFI_PASSWORD = "SLSU_BC_System_Wifi";
const char* SECOND_BACKUP_WIFI_SSID = "255.255.255.252";
const char* SECOND_BACKUP_WIFI_PASSWORD = "12345678";

// ======================================================
// TEMPORARY IT WIFI SETUP NETWORK
// ======================================================

const char* SETUP_AP_NAME = "SLSU-RFID-IT-SETUP";
const char* SETUP_AP_PASSWORD = "SLSU2026";

// ======================================================
// API
// ======================================================

const char* API_URL =
  "https://slsubcpatrol.site/api/rfid-scan";

const char* HEARTBEAT_URL =
  "https://slsubcpatrol.site/api/rfid-heartbeat";

// Generate with: php artisan rfid:issue-device-token ESP32-IT-01
// Keep the real token private and never commit it to GitHub.
#include "device_token.h"

// Use the trusted root certificates bundled with Arduino-ESP32 3.3.8.
extern const uint8_t caBundleStart[] asm("_binary_x509_crt_bundle_start");
extern const uint8_t caBundleEnd[] asm("_binary_x509_crt_bundle_end");

// IT Building checkpoint
#define DEVICE_UID "ESP32-IT-01"

// ======================================================
// RFID
// ======================================================

#define RFID_SS_PIN 5
#define RFID_RST_PIN 27

// ======================================================
// LCD
// ======================================================

#define LCD_SDA_PIN 21
#define LCD_SCL_PIN 22
#define LCD_COLUMNS 16
#define LCD_ROWS 2

// ======================================================
// 2-PIN / PASSIVE BUZZER
// KEEP THIS BUZZER TYPE AND CONTROL METHOD
// ======================================================

#define BUZZER_PIN 26

const unsigned long SCAN_COOLDOWN_MS = 3000;
const unsigned long SUCCESS_DUPLICATE_WINDOW_MS = 30000;
const unsigned long HEARTBEAT_INTERVAL_MS = 60000;
const int WIFI_CONNECT_ATTEMPTS = 40;
const int HTTP_TIMEOUT_MS = 65000;
const int HEARTBEAT_TIMEOUT_MS = 10000;
const int BUZZER_BOOST_GAP_MS = 35;
const unsigned long SCAN_PROOF_DISPLAY_MS = 10000;
const unsigned long NTP_SYNC_TIMEOUT_MS = 8000;
const long GMT_OFFSET_SEC = 8 * 60 * 60;
const int DAYLIGHT_OFFSET_SEC = 0;
const char* NTP_SERVER_1 = "pool.ntp.org";
const char* NTP_SERVER_2 = "time.nist.gov";

// ======================================================
// OBJECTS
// ======================================================

LiquidCrystal_I2C lcd(
  0x27,
  LCD_COLUMNS,
  LCD_ROWS
);

MFRC522 rfid(
  RFID_SS_PIN,
  RFID_RST_PIN
);

Preferences preferences;
WebServer server(80);
DNSServer dnsServer;

String lastUid = "";
unsigned long lastScanTime = 0;
String lastSuccessfulUid = "";
unsigned long lastSuccessfulScanTime = 0;
unsigned long lastHeartbeatTime = 0;
bool deviceTimeSynced = false;
bool readyClockActive = false;
bool scanProofActive = false;
unsigned long lastClockRenderMillis = 0;
unsigned long scanProofStartedAt = 0;

// ======================================================
// PASSIVE BUZZER TONE FUNCTION
// ======================================================

void playTone(
  int frequency,
  int durationMs
) {

  if (
    frequency <= 0 ||
    durationMs <= 0
  ) {
    return;
  }

  int halfPeriodUs =
    1000000L /
    frequency /
    2;

  long cycles =
    (long)frequency *
    durationMs /
    1000;

  for (
    long i = 0;
    i < cycles;
    i++
  ) {

    digitalWrite(
      BUZZER_PIN,
      HIGH
    );

    delayMicroseconds(
      halfPeriodUs
    );

    digitalWrite(
      BUZZER_PIN,
      LOW
    );

    delayMicroseconds(
      halfPeriodUs
    );
  }

  digitalWrite(
    BUZZER_PIN,
    LOW
  );
}

// ======================================================
// STRONGER PASSIVE BUZZER TONE
// ======================================================

void playStrongTone(
  int frequency,
  int durationMs
) {

  playTone(
    frequency,
    durationMs
  );

  delay(
    BUZZER_BOOST_GAP_MS
  );

  playTone(
    frequency,
    durationMs / 2
  );
}

// ======================================================
// BUZZER SOUND PATTERNS
// ======================================================

void successBeep() {

  playStrongTone(
    2600,
    220
  );

  delay(100);
}

void duplicateBeep() {

  playStrongTone(
    850,
    120
  );

  delay(150);

  playStrongTone(
    850,
    120
  );

  delay(150);
}

void failedBeep() {

  playStrongTone(
    1200,
    80
  );

  delay(100);

  playStrongTone(
    1200,
    80
  );

  delay(100);

  playStrongTone(
    1200,
    80
  );

  delay(100);
}

void unknownRfidBeep() {

  playStrongTone(
    850,
    70
  );

  delay(90);

  playStrongTone(
    850,
    70
  );

  delay(90);

  playStrongTone(
    850,
    70
  );

  delay(90);

  playStrongTone(
    850,
    70
  );

  delay(90);
}

void readyBeep() {

  playStrongTone(
    2000,
    60
  );

  delay(80);

  playStrongTone(
    2000,
    60
  );

  delay(80);
}

// ======================================================
// LCD FUNCTIONS
// ======================================================

String fitLcdText(
  String text
) {

  if (
    text.length() >
    LCD_COLUMNS
  ) {

    return text.substring(
      0,
      LCD_COLUMNS
    );
  }

  while (
    text.length() <
    LCD_COLUMNS
  ) {

    text += " ";
  }

  return text;
}

void lcdMessage(
  String line1,
  String line2 = ""
) {

  readyClockActive = false;
  scanProofActive = false;

  lcd.clear();

  lcd.setCursor(
    0,
    0
  );

  lcd.print(
    fitLcdText(
      line1
    )
  );

  lcd.setCursor(
    0,
    1
  );

  lcd.print(
    fitLcdText(
      line2
    )
  );
}

bool syncDeviceTime() {

  if (WiFi.status() != WL_CONNECTED) {
    deviceTimeSynced = false;
    return false;
  }

  configTime(
    GMT_OFFSET_SEC,
    DAYLIGHT_OFFSET_SEC,
    NTP_SERVER_1,
    NTP_SERVER_2
  );

  struct tm timeInfo;
  deviceTimeSynced = getLocalTime(
    &timeInfo,
    NTP_SYNC_TIMEOUT_MS
  );

  Serial.println(
    deviceTimeSynced
      ? "Device time synchronized."
      : "Device time synchronization failed."
  );

  return deviceTimeSynced;
}

String deviceClockLabel() {

  struct tm timeInfo;

  if (
    !deviceTimeSynced ||
    !getLocalTime(
      &timeInfo,
      10
    )
  ) {
    deviceTimeSynced = false;
    return "";
  }

  char buffer[17];

  strftime(
    buffer,
    sizeof(buffer),
    "%m/%d/%y %I:%M%p",
    &timeInfo
  );

  return String(buffer);
}

void renderReadyClock() {

  String clockLabel = deviceClockLabel();

  lcdMessage(
    "PATROLTAP READY",
    clockLabel.length() > 0
      ? clockLabel
      : "TIME SYNC NEEDED"
  );

  readyClockActive = true;
  scanProofActive = false;
  lastClockRenderMillis = millis();
}

void showScanProofScreen() {

  String clockLabel = deviceClockLabel();

  lcdMessage(
    "SCAN SUCCESSFUL",
    clockLabel.length() > 0
      ? clockLabel
      : "TIME SYNC NEEDED"
  );

  readyClockActive = false;
  scanProofActive = true;
  scanProofStartedAt = millis();
}

void updatePatrolTapDisplay() {

  if (scanProofActive) {
    if (
      millis() - scanProofStartedAt >=
      SCAN_PROOF_DISPLAY_MS
    ) {
      scanProofActive = false;
      renderReadyClock();
    }

    return;
  }

  if (
    readyClockActive &&
    millis() - lastClockRenderMillis >= 1000
  ) {
    renderReadyClock();
  }
}

// ======================================================
// READY SCREEN
// ======================================================

void showReady() {

  renderReadyClock();

  readyBeep();
}

void finishScanScreen(
  int waitMs = 2500
) {

  delay(
    waitMs
  );

  showReady();
}

// ======================================================
// WIFI PASSWORD STORAGE
// ======================================================

String getSavedWiFiPassword() {

  preferences.begin(
    "wifi-config",
    true
  );

  String password =
    preferences.getString(
      "password",
      ""
    );

  preferences.end();

  return password;
}

void saveWiFiPassword(
  String password
) {

  preferences.begin(
    "wifi-config",
    false
  );

  preferences.putString(
    "password",
    password
  );

  preferences.end();

  Serial.println(
    "New WiFi password saved."
  );
}

// ======================================================
// WIFI SETUP WEB PAGE
// ======================================================

String setupPage() {

  String html = R"rawliteral(

<!DOCTYPE html>

<html>

<head>

<meta name="viewport"
content="width=device-width, initial-scale=1">

<title>SLSU RFID WiFi Setup</title>

<style>

body {
  font-family: Arial, sans-serif;
  background: #f4f7fb;
  margin: 0;
  padding: 25px;
}

.container {
  max-width: 420px;
  margin: auto;
  background: white;
  padding: 25px;
  border-radius: 15px;
  box-shadow: 0px 4px 15px rgba(0,0,0,0.15);
}

h2 {
  color: #123f73;
  text-align: center;
}

.info {
  background: #eef5ff;
  padding: 12px;
  border-radius: 8px;
  margin-bottom: 20px;
}

label {
  font-weight: bold;
}

.password-field {
  position: relative;
  margin-top: 8px;
  margin-bottom: 18px;
}

.password-field input {
  width: 100%;
  padding: 13px 52px 13px 13px;
  border: 1px solid #ccc;
  border-radius: 8px;
  box-sizing: border-box;
  font-size: 16px;
}

button {
  width: 100%;
  padding: 14px;
  background: #123f73;
  color: white;
  border: none;
  border-radius: 8px;
  font-size: 16px;
}

button:hover {
  background: #0b315b;
}

button.password-toggle {
  position: absolute;
  top: 50%;
  right: 8px;
  width: 40px;
  padding: 8px;
  transform: translateY(-50%);
  background: transparent;
  color: #123f73;
  border: none;
  cursor: pointer;
}

button.password-toggle:hover {
  background: #eef5ff;
}

button.password-toggle svg {
  display: block;
}

.small {
  text-align: center;
  font-size: 13px;
  color: #666;
  margin-top: 15px;
}

</style>

</head>

<body>

<div class="container">

<h2>SLSU RFID WiFi Setup</h2>

<div class="info">

<strong>Primary Campus WiFi:</strong><br>

BITS 01

<br><br>

Fallback WiFi:<br>
SLSU BC Students' Wifi<br>
SystemWi-Fi<br>
255.255.255.252

</div>

<form action="/save" method="POST">

<label>
Enter New WiFi Password:
</label>

<div class="password-field">
<input
id="wifi-password"
type="password"
name="password"
required
placeholder="Enter campus WiFi password">
<button
class="password-toggle"
type="button"
aria-label="Show password"
onclick="togglePassword()">
<svg id="eye-open" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"></path>
<circle cx="12" cy="12" r="3"></circle>
</svg>
<svg id="eye-closed" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" style="display:none" aria-hidden="true">
<path d="M3 3l18 18"></path>
<path d="M10.6 10.6a3 3 0 0 0 4.2 4.2"></path>
<path d="M9.9 5.2A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.8 17.8 0 0 1-3.2 4.2"></path>
<path d="M6.1 6.1A17.4 17.4 0 0 0 2 12s3.5 7 10 7c1.4 0 2.7-.3 3.9-.8"></path>
</svg>
</button>
</div>

<button type="submit">
Save Password
</button>

</form>

<div class="small">
IT Building RFID Checkpoint
</div>

</div>

<script>
function togglePassword() {
  var input = document.getElementById('wifi-password');
  var openIcon = document.getElementById('eye-open');
  var closedIcon = document.getElementById('eye-closed');
  var showPassword = input.type === 'password';
  input.type = showPassword ? 'text' : 'password';
  openIcon.style.display = showPassword ? 'none' : 'block';
  closedIcon.style.display = showPassword ? 'block' : 'none';
}
</script>

</body>

</html>

)rawliteral";

  return html;
}

// ======================================================
// START WIFI SETUP PORTAL
// ======================================================

void startWiFiSetupPortal() {

  Serial.println();

  Serial.println(
    "============================="
  );

  Serial.println(
    "STARTING IT WIFI SETUP MODE"
  );

  Serial.println(
    "============================="
  );

  lcdMessage(
    "WiFi Setup Mode",
    "Use Phone"
  );

  failedBeep();

  // Disconnect failed campus WiFi
  WiFi.disconnect(true);

  delay(1000);

  // ESP32 becomes its own temporary WiFi
  WiFi.mode(
    WIFI_AP
  );

  WiFi.softAP(
    SETUP_AP_NAME,
    SETUP_AP_PASSWORD
  );

  IPAddress apIP =
    WiFi.softAPIP();

  Serial.print(
    "Setup WiFi: "
  );

  Serial.println(
    SETUP_AP_NAME
  );

  Serial.print(
    "Setup Password: "
  );

  Serial.println(
    SETUP_AP_PASSWORD
  );

  Serial.print(
    "Setup IP: "
  );

  Serial.println(
    apIP
  );

  lcdMessage(
    "IT WiFi Setup",
    "Use Phone"
  );

  // ==================================================
  // DNS
  // ==================================================

  dnsServer.start(
    53,
    "*",
    apIP
  );

  // ==================================================
  // MAIN SETUP PAGE
  // ==================================================

  server.on(
    "/",
    HTTP_GET,
    []() {

      server.send(
        200,
        "text/html",
        setupPage()
      );
    }
  );

  // ==================================================
  // SAVE NEW PASSWORD
  // ==================================================

  server.on(
    "/save",
    HTTP_POST,
    []() {

      if (
        server.hasArg(
          "password"
        )
      ) {

        String newPassword =
          server.arg(
            "password"
          );

        newPassword.trim();

        if (
          newPassword.length() >= 8
        ) {

          saveWiFiPassword(
            newPassword
          );

          String successPage = R"rawliteral(

<!DOCTYPE html>

<html>

<head>

<meta name="viewport"
content="width=device-width, initial-scale=1">

<title>Password Saved</title>

<style>

body {
  font-family: Arial;
  text-align: center;
  padding: 40px;
  background: #f4f7fb;
}

.box {
  max-width: 400px;
  margin: auto;
  background: white;
  padding: 30px;
  border-radius: 15px;
}

h2 {
  color: #123f73;
}

</style>

</head>

<body>

<div class="box">

<h2>Password Saved</h2>

<p>
The new campus WiFi password has been saved.
</p>

<p>
The IT Building RFID device will restart automatically.
</p>

</div>

</body>

</html>

)rawliteral";

          server.send(
            200,
            "text/html",
            successPage
          );

          lcdMessage(
            "Password Saved",
            "Restarting..."
          );

          successBeep();

          delay(3000);

          ESP.restart();
        }

        else {

          server.send(
            400,
            "text/plain",
            "Password must contain at least 8 characters."
          );
        }
      }

      else {

        server.send(
          400,
          "text/plain",
          "Password missing."
        );
      }
    }
  );

  // ==================================================
  // REDIRECT UNKNOWN PAGES
  // ==================================================

  server.onNotFound(
    []() {

      server.sendHeader(
        "Location",
        "/"
      );

      server.send(
        302,
        "text/plain",
        ""
      );
    }
  );

  server.begin();

  Serial.println(
    "IT WiFi setup portal started."
  );

  Serial.println(
    "Connect phone to:"
  );

  Serial.println(
    SETUP_AP_NAME
  );

  Serial.println(
    "Then open:"
  );

  Serial.println(
    "192.168.4.1"
  );

  // Keep configuration portal running
  while (true) {

    dnsServer.processNextRequest();

    server.handleClient();

    delay(2);
  }
}

// ======================================================
// WIFI CONNECTION
// ======================================================

bool hasConfiguredText(
  const char* value
) {

  return value != nullptr &&
    String(value).length() > 0;
}

bool tryWiFiNetwork(
  const char* ssid,
  const char* password
) {

  if (
    !hasConfiguredText(ssid)
  ) {

    return false;
  }

  Serial.print(
    "Trying WiFi: "
  );

  Serial.println(
    ssid
  );

  lcdMessage(
    "Trying WiFi",
    String(ssid)
  );

  WiFi.disconnect();

  delay(500);

  WiFi.mode(
    WIFI_STA
  );

  WiFi.setSleep(
    false
  );

  if (
    hasConfiguredText(password)
  ) {

    WiFi.begin(
      ssid,
      password
    );
  }
  else {

    WiFi.begin(
      ssid
    );
  }

  int attempts = 0;

  while (
    WiFi.status() != WL_CONNECTED &&
    attempts < WIFI_CONNECT_ATTEMPTS
  ) {

    delay(500);

    Serial.print(".");

    attempts++;
  }

  Serial.println();

  if (
    WiFi.status() == WL_CONNECTED
  ) {

    return true;
  }

  Serial.print(
    "Failed WiFi: "
  );

  Serial.println(
    ssid
  );

  return false;
}

void showWiFiConnected() {

  Serial.println(
    "WiFi Connected"
  );

  Serial.print(
    "SSID: "
  );

  Serial.println(
    WiFi.SSID()
  );

  Serial.print(
    "IP Address: "
  );

  Serial.println(
    WiFi.localIP()
  );

  Serial.print(
    "Device: "
  );

  Serial.println(
    DEVICE_UID
  );

  Serial.print(
    "API URL: "
  );

  Serial.println(
    API_URL
  );

  lcdMessage(
    "WiFi Connected",
    WiFi.SSID()
  );

  successBeep();

  delay(1500);

  syncDeviceTime();

  showReady();
}

void connectWiFi() {

  Serial.println();

  Serial.println(
    "Connecting IT device to campus WiFi..."
  );

  lcdMessage(
    "Connecting WiFi",
    "Please wait..."
  );

  String savedPassword =
    getSavedWiFiPassword();

  // ==================================================
  // PRIMARY WIFI USING SAVED PASSWORD
  // ==================================================

  if (
    savedPassword.length() > 0 &&
    tryWiFiNetwork(
      WIFI_SSID,
      savedPassword.c_str()
    )
  ) {

    showWiFiConnected();

    return;
  }

  if (
    savedPassword.length() == 0
  ) {

    Serial.println(
      "No saved password for primary WiFi."
    );
  }
  else {

    Serial.println(
      "Primary WiFi failed."
    );
  }

  // ==================================================
  // OPTIONAL OPEN WIFI FALLBACK
  // ==================================================

  if (
    tryWiFiNetwork(
      OPEN_WIFI_SSID,
      nullptr
    )
  ) {

    showWiFiConnected();

    return;
  }

  // ==================================================
  // OPTIONAL SECURED WIFI FALLBACK
  // ==================================================

  if (
    tryWiFiNetwork(
      BACKUP_WIFI_SSID,
      BACKUP_WIFI_PASSWORD
    )
  ) {

    showWiFiConnected();

    return;
  }

  if (
    tryWiFiNetwork(
      SECOND_BACKUP_WIFI_SSID,
      SECOND_BACKUP_WIFI_PASSWORD
    )
  ) {

    showWiFiConnected();

    return;
  }

  // ==================================================
  // ALL WIFI OPTIONS FAILED
  // ==================================================

  Serial.println();

  Serial.println(
    "All WiFi options failed."
  );

  Serial.println(
    "Starting IT WiFi setup portal..."
  );

  lcdMessage(
    "WiFi Setup",
    "Required"
  );

  delay(2000);

  startWiFiSetupPortal();
}

// =====================================================
// SEND READER HEARTBEAT TO LARAVEL
// =====================================================

String healthStatus(bool isOnline) {
  return isOnline ? "online" : "offline";
}

bool isRfidReaderOnline() {
  byte version =
    rfid.PCD_ReadRegister(
      MFRC522::VersionReg
    );

  return
    version != 0x00 &&
    version != 0xFF;
}

bool isLcdOnline() {
  Wire.beginTransmission(
    0x27
  );

  return
    Wire.endTransmission() == 0;
}

String deviceLastError(
  bool rfidOnline,
  bool lcdOnline
) {

  if (!rfidOnline) {
    return "RFID reader not responding";
  }

  if (!lcdOnline) {
    return "LCD not responding";
  }

  return "";
}

void sendHeartbeatToLaravel() {

  if (
    WiFi.status() != WL_CONNECTED
  ) {

    Serial.println(
      "Heartbeat skipped. WiFi disconnected."
    );

    return;
  }

  bool rfidOnline =
    isRfidReaderOnline();

  bool lcdOnline =
    isLcdOnline();

  String lastError =
    deviceLastError(
      rfidOnline,
      lcdOnline
    );

  String heartbeatEndpoint =
    String(HEARTBEAT_URL);

  Serial.println(
    "---------------------"
  );

  Serial.println(
    "Sending reader heartbeat..."
  );

  Serial.print(
    "Device: "
  );

  Serial.println(
    DEVICE_UID
  );

  Serial.print(
    "Heartbeat URL: "
  );

  Serial.println(
    heartbeatEndpoint
  );

  WiFiClientSecure client;

  client.setCACertBundle(caBundleStart, caBundleEnd - caBundleStart);

  HTTPClient http;

  if (
    !http.begin(
      client,
      heartbeatEndpoint
    )
  ) {

    Serial.println(
      "Invalid heartbeat URL"
    );

    return;
  }

  http.setTimeout(
    HEARTBEAT_TIMEOUT_MS
  );

  http.addHeader(
    "Content-Type",
    "application/json"
  );

  http.addHeader(
    "Accept",
    "application/json"
  );

  http.addHeader(
    "User-Agent",
    "ESP32-RFID-Heartbeat/1.0"
  );
  http.addHeader(
    "Authorization",
    String("Bearer ") + DEVICE_API_TOKEN
  );

  StaticJsonDocument<512> payload;

  payload["device_uid"] =
    DEVICE_UID;

  payload["wifi_status"] =
    "connected";

  payload["wifi_rssi"] =
    WiFi.RSSI();

  payload["local_ip"] =
    WiFi.localIP().toString();

  payload["rfid_status"] =
    healthStatus(
      rfidOnline
    );

  payload["lcd_status"] =
    healthStatus(
      lcdOnline
    );

  payload["buzzer_status"] =
    "ready";

  payload["firmware"] =
    "checkpoint-diagnostics-v1";

  payload["last_error"] =
    lastError;

  String requestBody;

  serializeJson(
    payload,
    requestBody
  );

  Serial.print(
    "Heartbeat Body: "
  );

  Serial.println(
    requestBody
  );

  int httpCode =
    http.POST(
      requestBody
    );

  String response =
    http.getString();

  Serial.print(
    "Heartbeat HTTP Code: "
  );

  Serial.println(
    httpCode
  );

  if (
    httpCode <= 0
  ) {

    Serial.print(
      "Heartbeat Error: "
    );

    Serial.println(
      http.errorToString(
        httpCode
      )
    );
  }

  else {

    Serial.println(
      "Heartbeat Response:"
    );

    Serial.println(
      response
    );
  }

  http.end();
}

void handleHeartbeat() {

  if (
    millis() -
    lastHeartbeatTime <
    HEARTBEAT_INTERVAL_MS
  ) {

    return;
  }

  lastHeartbeatTime =
    millis();

  sendHeartbeatToLaravel();
}

// ======================================================
// CHECK UNKNOWN RFID RESPONSE
// ======================================================

bool isUnknownRfidResponse(
  String response
) {

  StaticJsonDocument<1024> doc;

  DeserializationError error =
    deserializeJson(
      doc,
      response
    );

  if (error) {
    return false;
  }

  bool guardMissing =
    doc["guard"].isNull();

  String message =
    doc["message"] | "";

  String diagnostic =
    doc["diagnostic"] | "";

  String status =
    doc["status"] | "";

  String text =
    message +
    " " +
    diagnostic +
    " " +
    status;

  text.toLowerCase();

  bool mentionsUnknown =
    text.indexOf("unknown") >= 0 ||
    text.indexOf("unregistered") >= 0;

  bool mentionsCardOrGuard =
    text.indexOf("card") >= 0 ||
    text.indexOf("rfid") >= 0 ||
    text.indexOf("guard") >= 0;

  bool mentionsReaderOrCheckpoint =
    text.indexOf("reader") >= 0 ||
    text.indexOf("checkpoint") >= 0 ||
    text.indexOf("device") >= 0;

  return
    guardMissing ||
    mentionsUnknown ||
    (
      mentionsCardOrGuard &&
      !mentionsReaderOrCheckpoint
    );
}

// ======================================================
// SHOW GUARD NAME
// ======================================================

void showGuardName(
  String guardName
) {

  lcdMessage(
    "RFID ACCEPTED",
    guardName
  );

  if (
    guardName.length() >
    LCD_COLUMNS
  ) {

    delay(800);

    for (
      int i = 0;
      i <=
      guardName.length() -
      LCD_COLUMNS;
      i++
    ) {

      lcd.setCursor(
        0,
        1
      );

      lcd.print(
        guardName.substring(
          i,
          i + LCD_COLUMNS
        )
      );

      delay(300);
    }
  }

  delay(2000);

  showScanProofScreen();
}

// ======================================================
// GET RFID UID
// ======================================================

String getCardUid() {

  String uid = "";

  for (
    byte i = 0;
    i < rfid.uid.size;
    i++
  ) {

    if (
      rfid.uid.uidByte[i] <
      0x10
    ) {

      uid += "0";
    }

    uid += String(
      rfid.uid.uidByte[i],
      HEX
    );
  }

  uid.toUpperCase();

  return uid;
}

// ======================================================
// SEND SCAN TO LARAVEL
// ======================================================

void sendScanToLaravel(
  String rfidUid
) {

  if (
    WiFi.status() !=
    WL_CONNECTED
  ) {

    Serial.println(
      "WiFi disconnected"
    );

    lcdMessage(
      "WiFi Lost",
      "Reconnecting..."
    );

    connectWiFi();

    if (
      WiFi.status() !=
      WL_CONNECTED
    ) {

      Serial.println(
        "Cannot send scan. WiFi still disconnected."
      );

      failedBeep();

      lcdMessage(
        "Send Failed",
        "No WiFi"
      );

      finishScanScreen();

      return;
    }
  }

  Serial.println(
    "---------------------"
  );

  Serial.println(
    "Sending RFID Scan..."
  );

  Serial.print(
    "UID: "
  );

  Serial.println(
    rfidUid
  );

  Serial.print(
    "Device: "
  );

  Serial.println(
    DEVICE_UID
  );

  Serial.print(
    "API URL: "
  );

  Serial.println(
    API_URL
  );

  lcdMessage(
    "Sending Scan",
    "Wait response"
  );

  WiFiClientSecure client;

  client.setCACertBundle(caBundleStart, caBundleEnd - caBundleStart);

  HTTPClient http;

  if (
    !http.begin(
      client,
      API_URL
    )
  ) {

    Serial.println(
      "Invalid API URL"
    );

    failedBeep();

    lcdMessage(
      "Invalid URL",
      "Check API"
    );

    finishScanScreen();

    return;
  }

  http.setTimeout(
    HTTP_TIMEOUT_MS
  );

  http.addHeader(
    "Content-Type",
    "application/json"
  );

  http.addHeader(
    "Accept",
    "application/json"
  );

  http.addHeader(
    "User-Agent",
    "ESP32-RFID-Reader/1.0"
  );
  http.addHeader(
    "Authorization",
    String("Bearer ") + DEVICE_API_TOKEN
  );

  StaticJsonDocument<256> payload;

  payload["rfid_uid"] =
    rfidUid;

  payload["device_uid"] =
    DEVICE_UID;

  String requestBody;

  serializeJson(
    payload,
    requestBody
  );

  Serial.print(
    "Request Body: "
  );

  Serial.println(
    requestBody
  );

  int httpCode =
    http.POST(
      requestBody
    );

  String response =
    http.getString();

  Serial.print(
    "HTTP Code: "
  );

  Serial.println(
    httpCode
  );

  if (
    httpCode <= 0
  ) {

    Serial.print(
      "HTTP Error: "
    );

    Serial.println(
      http.errorToString(
        httpCode
      )
    );
  }

  Serial.println(
    "Server Response:"
  );

  Serial.println(
    response
  );

  // ==================================================
  // SUCCESS
  // ==================================================

  if (
    httpCode == 201 ||
    httpCode == 200
  ) {

    StaticJsonDocument<1024> doc;

    DeserializationError error =
      deserializeJson(
        doc,
        response
      );

    lastSuccessfulUid = rfidUid;
    lastSuccessfulScanTime = millis();

    successBeep();

    if (!error) {

      const char* status =
        doc["status"] |
        "accepted";

      const char* guardNameC =
        doc["guard"]["name"] |
        "Guard Found";

      String guardName =
        String(
          guardNameC
        );

      Serial.println(
        "RFID ACCEPTED"
      );

      Serial.print(
        "Guard: "
      );

      Serial.println(
        guardName
      );

      Serial.print(
        "Status: "
      );

      Serial.println(
        status
      );

      Serial.println(
        "Patrol logged"
      );

      showGuardName(
        guardName
      );
    }

    else {

      Serial.println(
        "RFID Accepted"
      );

      Serial.println(
        "Patrol logged"
      );

      showScanProofScreen();
    }
  }

  // ==================================================
  // SCAN DENIED
  // ==================================================

  else if (
    httpCode == 409
  ) {

    Serial.println(
      "Scan denied by server"
    );

    failedBeep();

    lcdMessage(
      "Scan Denied",
      "Contact Admin"
    );
  }

  // ==================================================
  // INVALID RFID
  // ==================================================

  else if (
    httpCode == 422
  ) {

    Serial.println(
      "Invalid RFID Scan"
    );

    Serial.println(
      "Check guard/card/checkpoint"
    );

    if (
      isUnknownRfidResponse(
        response
      )
    ) {

      unknownRfidBeep();

      lcdMessage(
        "Unknown RFID",
        "Not Registered"
      );
    }

    else {

      failedBeep();

      lcdMessage(
        "Invalid Scan",
        "Check Device"
      );
    }
  }

  // ==================================================
  // RFID NOT FOUND
  // ==================================================

  else if (
    httpCode == 404
  ) {

    Serial.println(
      "RFID not found"
    );

    unknownRfidBeep();

    lcdMessage(
      "Unknown RFID",
      "Not Registered"
    );
  }

  // ==================================================
  // NO SERVER REPLY
  // ==================================================

  else if (
    httpCode <= 0
  ) {

    Serial.println(
      "No Server Reply"
    );

    Serial.println(
      "Check API/WiFi"
    );

    failedBeep();

    lcdMessage(
      "No Server Reply",
      "Check API/WiFi"
    );
  }

  // ==================================================
  // SERVER ERROR
  // ==================================================

  else {

    Serial.print(
      "Server Error: "
    );

    Serial.println(
      httpCode
    );

    failedBeep();

    lcdMessage(
      "Server Error",
      String(httpCode)
    );
  }

  http.end();

  finishScanScreen();
}

// ======================================================
// SETUP
// ======================================================

void setup() {

  Serial.begin(
    115200
  );

  delay(1000);

  // ==================================================
  // PASSIVE BUZZER
  // ==================================================

  pinMode(
    BUZZER_PIN,
    OUTPUT
  );

  digitalWrite(
    BUZZER_PIN,
    LOW
  );

  // ==================================================
  // LCD
  // ==================================================

  Wire.begin(
    LCD_SDA_PIN,
    LCD_SCL_PIN
  );

  lcd.init();

  lcd.backlight();

  lcdMessage(
    "Campus RFID",
    "Starting..."
  );

  Serial.println(
    "Campus RFID Patrol System"
  );

  Serial.println(
    "IT Building Checkpoint"
  );

  // ==================================================
  // RFID
  // ==================================================

  SPI.begin();

  rfid.PCD_Init();

  Serial.println(
    "RFID Reader Ready"
  );

  // ==================================================
  // WIFI
  // ==================================================

  connectWiFi();

  sendHeartbeatToLaravel();

  lastHeartbeatTime =
    millis();

  Serial.println(
    "Ready to Scan RFID Card"
  );
}

// ======================================================
// MAIN LOOP
// ======================================================

void loop() {

  handleHeartbeat();
  updatePatrolTapDisplay();

  if (
    !rfid.PICC_IsNewCardPresent()
  ) {

    return;
  }

  if (
    !rfid.PICC_ReadCardSerial()
  ) {

    return;
  }

  String uid =
    getCardUid();

  Serial.print(
    "Scanned UID: "
  );

  Serial.println(
    uid
  );

  lcdMessage(
    "Card Detected",
    uid
  );

  if (
    uid == lastSuccessfulUid &&
    millis() -
    lastSuccessfulScanTime <
    SUCCESS_DUPLICATE_WINDOW_MS
  ) {

    Serial.println(
      "Successful RFID already scanned."
    );

    duplicateBeep();

    lcdMessage(
      "Scanned Twice",
      "Already Logged"
    );

    rfid.PICC_HaltA();

    rfid.PCD_StopCrypto1();

    delay(1200);

    showReady();

    return;
  }

  // ==================================================
  // DUPLICATE SCAN
  // ==================================================

  if (
    uid == lastUid &&
    millis() -
    lastScanTime <
    SCAN_COOLDOWN_MS
  ) {

    Serial.println(
      "Duplicate Scan"
    );

    duplicateBeep();

    lcdMessage(
      "Duplicate Scan",
      "Please wait"
    );

    rfid.PICC_HaltA();

    rfid.PCD_StopCrypto1();

    delay(1000);

    showReady();

    return;
  }

  lastUid =
    uid;

  lastScanTime =
    millis();

  Serial.println(
    "Processing RFID..."
  );

  lcdMessage(
    "Processing",
    "Please wait..."
  );

  sendScanToLaravel(
    uid
  );

  rfid.PICC_HaltA();

  rfid.PCD_StopCrypto1();

  Serial.println(
    "---------------------"
  );

  Serial.println(
    "Ready for next scan"
  );
}
