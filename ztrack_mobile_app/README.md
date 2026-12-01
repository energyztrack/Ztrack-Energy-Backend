# Ztrack Solar Ops — Unified Flutter Mobile Application

Unified Flutter mobile client supporting all 6 employee teams (`tele_sales`, `sales_executive`, `installer`, `documentator`, `subsidy_team`, `collection_team`) plus `super_admin` and `admin` oversight.

## Key Features
- **Dual Authentication:** Email + Password for all staff, plus 4-digit PIN + Phone keypad login for Field Installers (`/api/login`, `/api/installer/pin-login`).
- **Bilingual Installer UI (`हिंदी / English`):** Instant language switcher synced with `/api/profile/language`, icon-driven cards, 21-point Ztrack Work Order & equipment serial scanning (auto-deducting warehouse stock), and 21 mandatory geo-tagged camera proof uploads (including State & Central security cheques).
- **Sales Executive Field Tools:** Pincode-grouped visits, mandatory GPS site selfie, live quotation + WhatsApp share, follow-up postpone, and KYC/Signature Pad/Ztrack Site Assessment form with automatic discrepancy PDF generation.
- **Tele-Sales, Documentator, Subsidy & Collection Teams:** Lead queue with capacity gate badges (`<= 3 kW` Post-Connection vs `> 3 kW` Pre-Payment), compiled compliance PDF uploads, dual Central (PM Surya Ghar) + State portal tracking, and automated Collection Team reconciliation.

## Setup & Commands
```bash
flutter pub get
flutter analyze --no-fatal-infos
flutter test
flutter build web
flutter build apk --debug --dart-define=API_BASE_URL=https://api.ztrackenergy.com/api
```
