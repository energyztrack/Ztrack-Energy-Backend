# Ztrack Solar Ops — Unified Flutter Mobile Application

Unified Flutter mobile client supporting all 5 employee teams (`tele_sales`, `sales_executive`, `installer`, `documentator`, `subsidy_team`) plus `admin` oversight.

## Key Features
- **Dual Authentication:** Email + Password for all staff, plus 4-digit PIN + Phone keypad login for Field Installers (`/api/login`, `/api/login/pin`).
- **Bilingual Installer UI (`हिंदी / English`):** Instant language switcher synced with `/api/profile/language`, icon-driven cards, 20-item Ztrack Work Order, pre-dispatch `mobile_scanner` barcode scans (Panel, Inverter, ACDB, DCDB + 16 supply checks), 6-stage geo-tagged camera uploads, 10-second max audio voice note recorder, and gated Security Cheque capture.
- **Sales Executive Field Tools:** Pincode-grouped visits, mandatory GPS site selfie, live quotation + WhatsApp share, revert to Tele-Sales, and KYC/Signature Pad/Site Assessment form.
- **Tele-Sales, Documentator & Subsidy Team:** Lead queue with capacity gate badges (`<= 3 kW` Post-Connection vs `> 3 kW` Pre-Payment), PDF uploads, and dual Central (PM Surya Ghar) + State portal tracking.

## Setup & Commands
```bash
flutter pub get
flutter analyze --no-fatal-infos
flutter test
flutter build web
flutter build apk --debug --dart-define=API_BASE_URL=https://api.ztrackenergy.com/api
```
