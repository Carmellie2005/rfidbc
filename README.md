# SLSU BC Patrol

SLSU BC Patrol is a web-based security monitoring system for Southern Leyte State University - Bontoc Campus. It supports RFID checkpoint patrol logging, checklist verification, area selfie proof, incident reporting, supervisor review, notifications, and PDF documentation.

## Purpose

The system helps the Security and Safety Services Office monitor patrol activity, keep checkpoint visits traceable, and document incidents in a consistent digital format.

## Intended Users

- **Supervisors** manage guards, checkpoints, patrol logs, incident reports, reports, notifications, and audit records.
- **Security guards** scan assigned RFID checkpoints, submit checklist records, capture area selfie proof, and report incidents when needed.

## Main Features

- Guard profile and account management
- RFID checkpoint management
- Patrol log monitoring
- Area selfie proof for checkpoint visits
- Patrol checklist records
- Incident reporting with image evidence
- Supervisor dashboard and review tools
- Downloadable and printable PDF reports
- Audit trail for important system activity
- Browser web push notifications for new incident reports
- Installable PWA support for faster mobile access
- Light mode and dark mode interface

## Basic Workflow

1. Supervisor creates guard profiles and checkpoint records.
2. Guard scans an RFID checkpoint during patrol.
3. Guard completes checklist requirements and captures proof.
4. If an incident occurs, the guard submits an incident report with details and evidence.
5. Supervisor reviews patrol logs, incidents, audit records, and generated PDF reports.

## Emergency SOS

An active guard can hold the red **SOS** button for two seconds on a signed-in page. Releasing early cancels the hold. The server records the alert immediately, independently of RFID scans, checklists and photos. The browser then requests a single location fix. Guards can select an emergency category or retry location sharing. Supervisors can still respond without coordinates.

The receipt confirms that the server saved the alert. **Supervisor acknowledged** means a supervisor has explicitly accepted it. If delivery is unconfirmed, contact security by phone or radio and retry when connected. The app does not silently send old requests after reconnecting. Retrying an open alert does not create a second alert.

Supervisors can open **Monitoring → SOS Alerts** to see the guard, time, optional category and available coordinates. Acknowledge the alert, coordinate the response, then mark it resolved. Active requests refresh every five seconds while the page is visible. The audit trail records each action. The in-app notification is available to every supervisor. Browser push also requires configured VAPID keys, permission and a subscription on each receiving device.

For deployment, run `php artisan migrate` and `npm run build`, use HTTPS, and refresh any cached Laravel configuration. Set `CAMPUS_SECURITY_PHONE` to a verified campus security number to enable the call shortcut. With no configured number, the panel directs guards to contact security by phone or radio. Test with a designated guard and supervisor before operational use.

## Reports And Records

The system keeps records for:

- Guard profiles
- Checkpoints
- Patrol logs
- Checklist responses
- Checklist proof photos
- Area selfie proof
- Incident reports
- Audit trail records

## Privacy And Access

The system is role-based. Supervisor and guard accounts have different permissions. Sensitive deployment values, database credentials, server credentials, and private configuration files are not included in this public README.

### ESP32 authentication

Each reader sends its own Laravel Sanctum bearer token over HTTPS. Laravel checks the token's permission and device UID. Scans and heartbeats use the checkpoint registered to that UID. A conflicting checkpoint code returns HTTP 403. Enrollment readers have a separate permission.

For a new reader, run the matching command on the Laravel server that will receive the requests. Replace the example UID with the sketch's `DEVICE_UID`.

```sh
php artisan rfid:issue-device-token ESP32-CAN-01
php artisan rfid:issue-device-token ESP32-REG-01 --enrollment
```

Reissuing a token for the same owner, role and UID immediately revokes the old token. Keep the existing token when rebuilding a working reader.

For Arduino IDE, copy [device_token.example.h](hardware/device_token.example.h) to `device_token.h` beside the reader's `.ino` file. Paste the complete token without the `Bearer ` prefix. Build with Arduino-ESP32 3.3.8 and upload to the matching board. For [PlatformIO](hardware/slsu_bontoc_patrol_pio/README.md), set `DEVICE_API_TOKEN` in the local `include/secrets.h` for the selected reader. Git ignores both local headers. Keep firmware binaries private as well.

### Request limits

| Traffic | Limit per minute |
| --- | --- |
| API, including missing or invalid tokens | 180 per source IP across all API routes |
| Authenticated API | 60 per token across all API routes |
| Login POST | 10 per IP, plus the existing 30-second lockout after five failed attempts for the same login and IP |
| Password confirmation and verification email POSTs | 6 per user for each action |
| Other web POSTs | 30 per user per route |

Exceeding a route limit returns HTTP 429 with a `Retry-After` header in seconds. Browser page loads do not use the POST allowance. The limits use Laravel's cache. Use a shared cache if multiple servers handle requests.

If a reverse proxy forwards traffic to Laravel, set `TRUSTED_PROXIES` to its comma-separated IP addresses or CIDR ranges so the IP limits distinguish clients. Leave it empty for direct connections. Refresh any cached Laravel configuration after deployment.

## Project Team

- Carmela B. Hernandez - Lead Programmer
- Cherry Ann R. Himo - Documentation Specialist
- Clarice R. Gumapi - System Analyst
- Karyl G. Viure - Quality Assurance

## Project Status

This repository contains the SLSU BC Patrol capstone system prepared for stakeholder review and deployment reference.
