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
  String get stagesTitle => isHindi ? '6-चरणीय इंस्टॉलेशन फोटो' : '6-Stage Geo-Tagged Photos';
  String get captureGeoPhoto => isHindi ? 'GPS फोटो अपलोड करें' : 'Capture GPS Photo';
  String get voiceNoteTitle => isHindi ? 'वॉइस नोट (अधिकतम 10 सेकंड)' : 'Voice Note (Max 10 sec)';
  String get startRecording => isHindi ? 'रिकॉर्डिंग शुरू करें' : 'Hold / Tap to Record (10s)';
  String get stopRecording => isHindi ? 'रिकॉर्डिंग रोकें और भेजें' : 'Stop & Upload';
  String get securityChequeTitle => isHindi ? 'अंतिम सिक्योरिटी चेक अपलोड' : 'Final Security Cheque Gate';
  String get securityChequeLocked => isHindi
      ? 'पहले सभी 4 बारकोड स्कैन और सभी 6 फोटो चरण पूरे करें।'
      : 'Complete all 4 barcode scans and all 6 stage photos to unlock.';
  String get chequeNumber => isHindi ? 'चेक नंबर' : 'Cheque Number';
  String get captureCheque => isHindi ? 'चेक फोटो लें और सबमिट करें' : 'Capture Cheque & Transfer to Docs';

  // Other Roles
  String get teleSalesTitle => isHindi ? 'टेली-सेल्स लीड कतार' : 'Tele-Sales Lead Queue';
  String get salesExecTitle => isHindi ? 'साइट विजिट शेड्यूल' : 'Assigned Site Visits';
  String get documentatorTitle => isHindi ? 'दस्तावेज़ और नोटरी डेस्क' : 'Documentator Desk';
  String get subsidyTitle => isHindi ? 'दोहरी सब्सिडी ट्रैकर' : 'Dual Subsidy Tracker';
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
