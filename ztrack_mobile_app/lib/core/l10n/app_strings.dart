import 'package:flutter/material.dart';

class AppStrings {
  final String lang;
  const AppStrings(this.lang);

  bool get isHindi => lang == 'hi';

  String get appTitle => isHindi ? 'ज़ेडट्रैक एनर्जी (Ztrack)' : 'Ztrack Solar Ops';
  String get loginTitle => isHindi ? 'कर्मचारी लॉगिन' : 'Employee Sign In';
  String get emailLoginTab => isHindi ? 'ईमेल और पासवर्ड' : 'Email & Password';
  String get pinLoginTab => isHindi ? '4-अंकीय पिन (इंस्टॉलर)' : '4-Digit PIN (Installer)';
  String get phoneLabel => isHindi ? 'मोबाइल नंबर' : 'Phone Number';
  String get pinLabel => isHindi ? '4-अंकीय पिन' : '4-Digit PIN';
  String get signIn => isHindi ? 'लॉगिन करें' : 'Sign In';
  String get logout => isHindi ? 'लॉगआउट' : 'Logout';
  String get languageToggle => isHindi ? 'English' : 'हिंदी';

  // Installer Work Order & Stages
  String get myInstallations => isHindi ? 'मेरे इंस्टॉलेशन प्रोजेक्ट' : 'My Installations';
  String get workOrderTitle => isHindi ? '20-आइटम वर्क ऑर्डर' : '20-Item Work Order';
  String get mandatoryBarcodes => isHindi ? 'अनिवार्य बारकोड स्कैन (4 आइटम)' : 'Pre-Dispatch Barcode Scans (4 Items)';
  String get supplyChecklist => isHindi ? 'सामग्री जांच सूची (16 आइटम)' : 'Supply Verification (16 Items)';
  String get scanBarcode => isHindi ? 'बारकोड स्कैन करें' : 'Scan Barcode';
  String get barcodeVerified => isHindi ? 'सत्यापित' : 'Verified';
  String get stagesTitle => isHindi ? '21-बिंदु इंस्टॉलेशन प्रमाण फोटो' : '21-Point Geo-Tagged Proofs';
  String get captureGeoPhoto => isHindi ? 'फोटो लें' : 'Capture';
  String get retakePhoto => isHindi ? 'रीटेक' : 'Retake';
  String get openLocationLink => isHindi ? 'लोकेशन लिंक खोलें' : 'Open Location Link';
  String get openSiteLocation => isHindi ? 'साइट लोकेशन खोलें' : 'Open Site Location';
  String get securityChequeTitle => isHindi ? 'सिक्योरिटी चेक फोटो (राज्य एवं केंद्र)' : 'Security Cheque Photos (State & Central)';
  String get securityChequeLocked => isHindi
      ? 'पहले सभी 4 बारकोड स्कैन और सभी 6 फोटो चरण पूरे करें।'
      : 'Complete all 4 barcode scans and all 6 stage photos to unlock.';
  String get chequeNumber => isHindi ? 'चेक नंबर' : 'Cheque Number';
  String get captureCheque => isHindi ? 'चेक फोटो लें और सबमिट करें' : 'Capture Cheque & Transfer to Docs';

  // Other Roles
  String get teleSalesTitle => isHindi ? 'टेली-सेल्स लीड कतार' : 'Tele-Sales Lead Queue';
  String get salesExecTitle => isHindi ? 'साइट विजिट शेड्यूल' : 'Assigned Site Visits';
  String get managerTitle => isHindi ? 'ऑपरेशंस मैनेजर कतार' : 'Operations Manager Queue';
  String get documentatorTitle => isHindi ? 'दस्तावेज़ और नोटरी डेस्क' : 'Documentator Desk';
  String get subsidyTitle => isHindi ? 'दोहरी सब्सिडी ट्रैकर' : 'Dual Subsidy Tracker';
  String get collectionTitle => isHindi ? 'सब्सिडी संग्रह और मिलान' : 'Collection Reconciliation';
  String get adminTitle => isHindi ? 'एडमिन ओवरसाइट' : 'Admin Oversight';
}

class AppTheme {
  static ThemeData get light {
    return ThemeData(
      useMaterial3: true,
      colorScheme: ColorScheme.fromSeed(
        seedColor: const Color(0xFFF59E0B),
        primary: const Color(0xFF0F172A),
        secondary: const Color(0xFFF59E0B),
        surface: const Color(0xFFF8FAFC),
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: Color(0xFF0F172A),
        foregroundColor: Colors.white,
        elevation: 0,
      ),
      cardTheme: CardThemeData(
        elevation: 1,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        color: Colors.white,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      ),
    );
  }
}
