class QaSampleSpec {
  final String proofCode;
  final String stepCode;
  final String shortTitleEn;
  final String shortTitleHi;
  final String headerEn;
  final String headerHi;
  final String subtitleEn;
  final String subtitleHi;
  final String requirementEn;
  final String requirementHi;
  final String assetPath;

  const QaSampleSpec({
    required this.proofCode,
    required this.stepCode,
    required this.shortTitleEn,
    required this.shortTitleHi,
    required this.headerEn,
    required this.headerHi,
    required this.subtitleEn,
    required this.subtitleHi,
    required this.requirementEn,
    required this.requirementHi,
    required this.assetPath,
  });
}

class FinalChecklistItemSpec {
  final int index;
  final String en;
  final String hi;

  const FinalChecklistItemSpec({
    required this.index,
    required this.en,
    required this.hi,
  });
}

const Map<String, QaSampleSpec> kQaSampleCatalog = {
  'clamp_tightness': QaSampleSpec(
    proofCode: 'clamp_tightness',
    stepCode: '1-A',
    shortTitleEn: '1-A. Clamp Tightness',
    shortTitleHi: '1-A. क्लैंप टाइटनेस',
    headerEn: '1-A. MODULE TIGHTNESS - CLAMP TYPE',
    headerHi: '1-A. मॉड्यूल टाइटनेस - क्लैंप टाइप',
    subtitleEn: 'Torque mark & clamp fixing verified.',
    subtitleHi: 'टॉर्क मार्क और क्लैंप कसना स्पष्ट दिखना चाहिए।',
    requirementEn:
        'Take a close and clear photo of the module clamp / mounting point. Clamp tightness and fixing should be clearly visible.',
    requirementHi:
        'मॉड्यूल क्लैंप / माउंटिंग पॉइंट की पास से स्पष्ट फोटो लें। क्लैंप की मजबूती और टॉर्क मार्क साफ दिखना चाहिए।',
    assetPath: 'assets/qa_samples/clamp_tightness.jpg',
  ),
  'mc4_connector_panel': QaSampleSpec(
    proofCode: 'mc4_connector_panel',
    stepCode: '1-B',
    shortTitleEn: '1-B. Panel MC4 & Loop',
    shortTitleHi: '1-B. पैनल MC4 और लूप',
    headerEn: '1-B. MC4 CONNECTOR - STRING CABLES & LOOP',
    headerHi: '1-B. MC4 कनेक्टर - स्ट्रिंग केबल और लूप',
    subtitleEn: 'String MC4 lock & drip loop clear.',
    subtitleHi: 'स्ट्रिंग MC4 लॉक और ड्रिप लूप साफ दिखना चाहिए।',
    requirementEn:
        'Take a clear photo of the MC4 connector for string cables and loop. The connector and cable connection must be clearly visible.',
    requirementHi:
        'स्ट्रिंग केबल और लूप के MC4 कनेक्टर की स्पष्ट फोटो लें। कनेक्टर लॉक और केबल कनेक्शन साफ दिखना चाहिए।',
    assetPath: 'assets/qa_samples/mc4_connector_panel.jpg',
  ),
  'structure_earthing': QaSampleSpec(
    proofCode: 'structure_earthing',
    stepCode: '2-A',
    shortTitleEn: '2-A. Structure Earthing',
    shortTitleHi: '2-A. स्ट्रक्चर अर्थिंग',
    headerEn: '2-A. STRUCTURE - EARTHING CONNECTION',
    headerHi: '2-A. स्ट्रक्चर - अर्थिंग कनेक्शन',
    subtitleEn: 'GI structure lug, bolt & green earthing wire clear.',
    subtitleHi: 'स्ट्रक्चर अर्थिंग लग, नट-बोल्ट और हरा तार स्पष्ट हो।',
    requirementEn:
        'Take a clear close-up of the structure earthing lug and bolted connection showing bare metal contact and green earthing conductor.',
    requirementHi:
        'स्ट्रक्चर पर अर्थिंग लग और बोल्ट कनेक्शन की पास से स्पष्ट फोटो लें जिसमें हरा अर्थिंग तार और कसाव साफ दिखे।',
    assetPath: 'assets/qa_samples/structure_earthing.jpg',
  ),
  'panel_to_panel_earthing': QaSampleSpec(
    proofCode: 'panel_to_panel_earthing',
    stepCode: '2-B',
    shortTitleEn: '2-B. Panel to Panel Earthing',
    shortTitleHi: '2-B. पैनल से पैनल अर्थिंग',
    headerEn: '2-B. MODULE - PANEL TO PANEL EARTHING',
    headerHi: '2-B. मॉड्यूल - पैनल से पैनल अर्थिंग',
    subtitleEn: 'Module frame bonding jumper & lugs clear.',
    subtitleHi: 'दोनों पैनल फ्रेम के बीच अर्थिंग जंपर वायर स्पष्ट हो।',
    requirementEn:
        'Take a clear photo of the panel-to-panel earthing jumper wire bolted firmly to adjacent module frames.',
    requirementHi:
        'दो पैनल फ्रेम के बीच जुड़े अर्थिंग जंपर तार और दोनों लग्स की स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/panel_to_panel_earthing.jpg',
  ),
  'inverter_mc4_tightness': QaSampleSpec(
    proofCode: 'inverter_mc4_tightness',
    stepCode: '3-A',
    shortTitleEn: '3-A. Inverter MC4 Tightness',
    shortTitleHi: '3-A. इन्वर्टर MC4 टाइटनेस',
    headerEn: '3-A. INVERTER - MC4 CONNECTOR TIGHTNESS',
    headerHi: '3-A. इन्वर्टर - MC4 कनेक्टर टाइटनेस',
    subtitleEn: 'Close-up of DC input MC4 locks.',
    subtitleHi: 'इन्वर्टर DC इनपुट MC4 लॉक्स की पास से फोटो।',
    requirementEn:
        'Take a close-up photo showing the inverter-side MC4 connectors and their connection/tightness clearly.',
    requirementHi:
        'इन्वर्टर के नीचे लगे DC MC4 कनेक्टर और उनके कसाव की पास से स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/inverter_mc4_tightness.jpg',
  ),
  'inverter_make_type': QaSampleSpec(
    proofCode: 'inverter_make_type',
    stepCode: '3-B',
    shortTitleEn: '3-B. Make & Type Sticker',
    shortTitleHi: '3-B. मेक और टाइप स्टिकर',
    headerEn: '3-B. INVERTER - TYPE & MAKE / STICKER PHOTO',
    headerHi: '3-B. इन्वर्टर - टाइप और मेक / स्टिकर फोटो',
    subtitleEn: 'Readable model & brand nameplate.',
    subtitleHi: 'मॉडल और ब्रांड नेमप्लेट पढ़ने योग्य हो।',
    requirementEn:
        'Take a clear photo of the inverter identification sticker/nameplate. The TYPE and MAKE must be readable. This is the dedicated sticker/nameplate photo.',
    requirementHi:
        'इन्वर्टर के पहचान स्टिकर/नेमप्लेट की साफ फोटो लें। TYPE और MAKE स्पष्ट रूप से पढ़ने योग्य होने चाहिए।',
    assetPath: 'assets/qa_samples/inverter_make_type.jpg',
  ),
  'inverter_with_acdb_dcdb': QaSampleSpec(
    proofCode: 'inverter_with_acdb_dcdb',
    stepCode: '3-C',
    shortTitleEn: '3-C. Inverter Pic with ACDB & DCDB',
    shortTitleHi: '3-C. ACDB और DCDB के साथ इन्वर्टर',
    headerEn: '3-C. INVERTER - SPACE FROM ALL SIDES / 25 CM GAP',
    headerHi: '3-C. इन्वर्टर - चारों तरफ 25 सेमी दूरी',
    subtitleEn: 'Full wall view verifying mandatory 25 cm clearance.',
    subtitleHi: 'पूरी दीवार के साथ अनिवार्य 25 सेमी गैप स्पष्ट दिखे।',
    requirementEn:
        'Take a full installation photo showing the inverter and the surrounding clearance. Inverter and nearby ACDB/DCDB must maintain the required 25 cm clearance where applicable, and the gap must be clearly visible.',
    requirementHi:
        'इन्वर्टर और आसपास के ACDB/DCDB की पूरी दीवार की फोटो लें ताकि अनिवार्य 25 सेमी दूरी साफ दिखाई दे।',
    assetPath: 'assets/qa_samples/inverter_with_acdb_dcdb.jpg',
  ),
  'inverter_earthing': QaSampleSpec(
    proofCode: 'inverter_earthing',
    stepCode: '3-D',
    shortTitleEn: '3-D. Inverter Earthing Photo',
    shortTitleHi: '3-D. इन्वर्टर अर्थिंग फोटो',
    headerEn: '3-D. INVERTER - EARTHING CONNECTION',
    headerHi: '3-D. इन्वर्टर - अर्थिंग कनेक्शन',
    subtitleEn: 'Close-up of chassis green earthing lug & screw.',
    subtitleHi: 'चेसिस ग्रीन अर्थिंग लग और स्क्रू की पास से फोटो।',
    requirementEn:
        'Take a separate close-up photo of the inverter earthing connection. Earthing wire, termination and connection point should be clearly visible.',
    requirementHi:
        'इन्वर्टर बॉडी अर्थिंग कनेक्शन की अलग पास से फोटो लें। अर्थिंग तार और टर्मिनेशन बिंदु साफ दिखना चाहिए।',
    assetPath: 'assets/qa_samples/inverter_earthing.jpg',
  ),
  'inverter_serial_photo': QaSampleSpec(
    proofCode: 'inverter_serial_photo',
    stepCode: '3-E',
    shortTitleEn: '3-E. Inverter Serial No.',
    shortTitleHi: '3-E. इन्वर्टर सीरियल नंबर',
    headerEn: '3-E. INVERTER - SERIAL NUMBER',
    headerHi: '3-E. इन्वर्टर - सीरियल नंबर',
    subtitleEn: 'Sharp serial label & app entry.',
    subtitleHi: 'साफ सीरियल लेबल और ऐप में सही एंट्री।',
    requirementEn:
        'Take a sharp close-up of the inverter serial number label/nameplate and make sure the serial number is readable. Enter the same number in the QA/app.',
    requirementHi:
        'इन्वर्टर सीरियल नंबर लेबल की स्पष्ट क्लोज-अप फोटो लें और सुनिश्चित करें कि सीरियल नंबर पढ़ने योग्य है।',
    assetPath: 'assets/qa_samples/inverter_serial_photo.jpg',
  ),
  'earthing_pit_photo': QaSampleSpec(
    proofCode: 'earthing_pit_photo',
    stepCode: '4-A',
    shortTitleEn: '4-A. Earthing Pit Testing Photo',
    shortTitleHi: '4-A. अर्थिंग पिट टेस्टिंग फोटो',
    headerEn: '4-A. EARTH PIT TESTING',
    headerHi: '4-A. अर्थ पिट टेस्टिंग',
    subtitleEn: 'Digital earth tester showing ohm reading on site.',
    subtitleHi: 'साइट पर डिजिटल अर्थ टेस्टर में ओम रीडिंग दिखे।',
    requirementEn:
        'Take a clear photo of earth-pit testing. Test activity/result should be visible enough for QA verification.',
    requirementHi:
        'अर्थ पिट टेस्टिंग की स्पष्ट फोटो लें। मीटर की रीडिंग QA जांच के लिए साफ दिखनी चाहिए।',
    assetPath: 'assets/qa_samples/earthing_pit_photo.jpg',
  ),
  'earthing_pit_connection': QaSampleSpec(
    proofCode: 'earthing_pit_connection',
    stepCode: '4-B',
    shortTitleEn: '4-B. Pit Connection & Structure Bond',
    shortTitleHi: '4-B. अर्थ पिट कनेक्शन व टाइटनेस',
    headerEn: '4-B. EARTH PIT CONNECTION - PROPER TIGHTNESS',
    headerHi: '4-B. अर्थ पिट कनेक्शन - उचित कसाव',
    subtitleEn: 'Bolted electrode clamp tightness clearly visible.',
    subtitleHi: 'इलेक्ट्रोड बोल्ट क्लैंप और हरा तार कसाव स्पष्ट दिखे।',
    requirementEn:
        'Take a close-up showing the earth-pit connection and proper tightness.',
    requirementHi:
        'अर्थ पिट इलेक्ट्रोड कनेक्शन और बोल्ट कसाव की पास से स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/earthing_pit_connection.jpg',
  ),
  'la_earthing_connection': QaSampleSpec(
    proofCode: 'la_earthing_connection',
    stepCode: '5-A',
    shortTitleEn: '5-A. LA Earthing Connection',
    shortTitleHi: '5-A. LA अर्थिंग कनेक्शन',
    headerEn: '5-A. LIGHTNING ARRESTER - EARTHING CONNECTION WITH LA',
    headerHi: '5-A. लाइटनिंग अरेस्टर - LA अर्थिंग कनेक्शन',
    subtitleEn: 'Down-conductor bolt at LA base.',
    subtitleHi: 'LA बेस पर डाउन-कंडक्टर बोल्ट कनेक्शन।',
    requirementEn:
        'Take a clear photo showing the Lightning Arrester (LA) earthing connection.',
    requirementHi:
        'लाइटनिंग अरेस्टर (LA) के बेस पर अर्थिंग कनेक्शन और बोल्ट की स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/la_earthing_connection.jpg',
  ),
  'la_with_solar_modules': QaSampleSpec(
    proofCode: 'la_with_solar_modules',
    stepCode: '5-B',
    shortTitleEn: '5-B. LA with Solar Modules',
    shortTitleHi: '5-B. सोलर मॉड्यूल के साथ LA',
    headerEn: '5-B. LIGHTNING ARRESTER - INSTALLATION WITH MODULES',
    headerHi: '5-B. लाइटनिंग अरेस्टर - सोलर मॉड्यूल के साथ इंस्टॉलेशन',
    subtitleEn: 'LA elevation above array roof.',
    subtitleHi: 'सोलर पैनल से ऊपर LA की ऊंचाई स्पष्ट दिखे।',
    requirementEn:
        'Take a clear installation photo showing the Lightning Arrester with the solar modules.',
    requirementHi:
        'सोलर मॉड्यूल के साथ लाइटनिंग अरेस्टर (LA) की ऊंचाई दिखाते हुए स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/la_with_solar_modules.jpg',
  ),
  'wire_to_earthing_pit': QaSampleSpec(
    proofCode: 'wire_to_earthing_pit',
    stepCode: '5-C',
    shortTitleEn: '5-C. Wire to Earth Pit',
    shortTitleHi: '5-C. अर्थ पिट तक LA तार',
    headerEn: '5-C. LIGHTNING ARRESTER - EARTHING WIRE TO EARTH PIT',
    headerHi: '5-C. लाइटनिंग अरेस्टर - अर्थ पिट तक तार',
    subtitleEn: 'Dedicated LA strip to earth rod.',
    subtitleHi: 'अर्थ रॉड तक अलग LA अर्थिंग तार/स्ट्रिप।',
    requirementEn:
        'Take a clear photo showing the earthing wire connection/route to the earth pit.',
    requirementHi:
        'अर्थ पिट रॉड से जुड़े LA अर्थिंग तार की स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/wire_to_earthing_pit.jpg',
  ),
  'acdb_termination': QaSampleSpec(
    proofCode: 'acdb_termination',
    stepCode: '6-A',
    shortTitleEn: '6-A. ACDB Termination',
    shortTitleHi: '6-A. ACDB टर्मिनेशन',
    headerEn: '6-A. ACDB - TERMINATION PHOTO',
    headerHi: '6-A. ACDB - टर्मिनेशन फोटो',
    subtitleEn: 'Uncropped MCB & lug wiring.',
    subtitleHi: 'बिना कटे MCB और टर्मिनल वायरिंग की फोटो।',
    requirementEn:
        'Take a clear photo of ACDB termination. Important terminals and wiring should be visible and not cropped.',
    requirementHi:
        'ACDB टर्मिनेशन की स्पष्ट फोटो लें। सभी मुख्य टर्मिनल और वायरिंग बिना कटे साफ दिखनी चाहिए।',
    assetPath: 'assets/qa_samples/acdb_termination.jpg',
  ),
  'acdb_spd_earthing': QaSampleSpec(
    proofCode: 'acdb_spd_earthing',
    stepCode: '6-B',
    shortTitleEn: '6-B. ACDB & SPD Earthing',
    shortTitleHi: '6-B. ACDB और SPD अर्थिंग',
    headerEn: '6-B. ACDB - SPD EARTHING & ACDB EARTHING CONNECTION',
    headerHi: '6-B. ACDB - SPD अर्थिंग व ACDB अर्थिंग कनेक्शन',
    subtitleEn: 'AC SPD & enclosure earth wires.',
    subtitleHi: 'AC SPD और बॉक्स के अर्थिंग तार स्पष्ट दिखें।',
    requirementEn:
        'Take a clear photo showing SPD earthing and ACDB earthing connections.',
    requirementHi:
        'ACDB के अंदर SPD अर्थिंग और बॉक्स अर्थिंग कनेक्शन की स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/acdb_spd_earthing.jpg',
  ),
  'data_logger_photo': QaSampleSpec(
    proofCode: 'data_logger_photo',
    stepCode: '7-A',
    shortTitleEn: '7-A. Data Logger Photo',
    shortTitleHi: '7-A. डेटा लॉगर फोटो',
    headerEn: '7-A. DATA LOGGER - PHYSICAL INSTALLATION',
    headerHi: '7-A. डेटा लॉगर - इंस्टॉलेशन फोटो',
    subtitleEn: 'Stick logger mounted on inverter.',
    subtitleHi: 'इन्वर्टर में लगा डेटा लॉगर साफ दिखना चाहिए।',
    requirementEn:
        'Take a clear photo showing physical installation/availability of the Data Logger.',
    requirementHi:
        'इन्वर्टर में लगे डेटा लॉगर की स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/data_logger_photo.jpg',
  ),
  'data_logger_serial_photo': QaSampleSpec(
    proofCode: 'data_logger_serial_photo',
    stepCode: '7-B',
    shortTitleEn: '7-B. Logger Serial No.',
    shortTitleHi: '7-B. डेटा लॉगर सीरियल नंबर',
    headerEn: '7-B. DATA LOGGER - SERIAL NUMBER',
    headerHi: '7-B. डेटा लॉगर - सीरियल नंबर',
    subtitleEn: 'Barcode & serial input verified.',
    subtitleHi: 'बारकोड व सीरियल नंबर पढ़ने योग्य और सत्यापित।',
    requirementEn:
        'Take a close-up of the Data Logger serial number. The number must be readable and entered correctly in the QA/app.',
    requirementHi:
        'डेटा लॉगर सीरियल नंबर की पास से स्पष्ट फोटो लें। नंबर पढ़ने योग्य और ऐप में सही दर्ज होना चाहिए।',
    assetPath: 'assets/qa_samples/data_logger_serial_photo.jpg',
  ),
  'dcdb_spd_earthing': QaSampleSpec(
    proofCode: 'dcdb_spd_earthing',
    stepCode: '8-A',
    shortTitleEn: '8-A. DCDB & SPD Earthing',
    shortTitleHi: '8-A. DCDB और SPD अर्थिंग',
    headerEn: '8-A. DCDB / AJB - SPD EARTHING',
    headerHi: '8-A. DCDB / AJB - SPD अर्थिंग',
    subtitleEn: 'DC SPD & fuse box earth bonds.',
    subtitleHi: 'DC SPD और फ्यूज़ बॉक्स अर्थिंग कनेक्शन स्पष्ट।',
    requirementEn:
        'Take a clear photo of DCDB/AJB SPD earthing. The connection and wiring should be clearly visible.',
    requirementHi:
        'DCDB/AJB बॉक्स में SPD अर्थिंग और वायरिंग की स्पष्ट फोटो लें।',
    assetPath: 'assets/qa_samples/dcdb_spd_earthing.jpg',
  ),
  'state_subsidy_security_cheque': QaSampleSpec(
    proofCode: 'state_subsidy_security_cheque',
    stepCode: '9-A',
    shortTitleEn: '9-A. State Subsidy Security Cheque',
    shortTitleHi: '9-A. राज्य सब्सिडी सिक्योरिटी चेक',
    headerEn: '9-A. STATE SUBSIDY - SECURITY CHEQUE PHOTO',
    headerHi: '9-A. राज्य सब्सिडी - सिक्योरिटी चेक फोटो',
    subtitleEn: 'Full uncropped signed cheque with MICR & payee clear.',
    subtitleHi: 'हस्ताक्षरित राज्य सब्सिडी चेक बिना कटे स्पष्ट लें।',
    requirementEn:
        'Take a clear, flat photo of the signed State Subsidy Security Cheque showing date, payee, amount, signature and MICR code without glare.',
    requirementHi:
        'हस्ताक्षरित राज्य सब्सिडी सिक्योरिटी चेक की सीधी व साफ फोटो लें जिसमें तारीख, नाम, हस्ताक्षर और MICR कोड साफ दिखे।',
    assetPath: 'assets/qa_samples/state_subsidy_security_cheque.jpg',
  ),
  'central_subsidy_security_cheque': QaSampleSpec(
    proofCode: 'central_subsidy_security_cheque',
    stepCode: '9-B',
    shortTitleEn: '9-B. Central Subsidy Security Cheque',
    shortTitleHi: '9-B. केंद्रीय सब्सिडी सिक्योरिटी चेक',
    headerEn: '9-B. CENTRAL SUBSIDY - SECURITY CHEQUE PHOTO',
    headerHi: '9-B. केंद्रीय सब्सिडी - सिक्योरिटी चेक फोटो',
    subtitleEn: 'Full uncropped signed cheque with MICR & payee clear.',
    subtitleHi: 'हस्ताक्षरित केंद्रीय सब्सिडी चेक बिना कटे स्पष्ट लें।',
    requirementEn:
        'Take a clear, flat photo of the signed Central Subsidy Security Cheque showing date, payee, amount, signature and MICR code without glare.',
    requirementHi:
        'हस्ताक्षरित केंद्रीय सब्सिडी सिक्योरिटी चेक की सीधी व साफ फोटो लें जिसमें तारीख, नाम, हस्ताक्षर और MICR कोड साफ दिखे।',
    assetPath: 'assets/qa_samples/central_subsidy_security_cheque.jpg',
  ),
};

const List<FinalChecklistItemSpec> kInstallerFinalChecklist = [
  FinalChecklistItemSpec(
    index: 1,
    en: 'Every required photo has been taken LIVE at the actual site.',
    hi: 'सभी आवश्यक फोटो वास्तविक साइट पर LIVE लिए गए हैं।',
  ),
  FinalChecklistItemSpec(
    index: 2,
    en: 'Photos are clear, sharp and taken with proper lighting.',
    hi: 'फोटो स्पष्ट, साफ और उचित रोशनी में लिए गए हैं।',
  ),
  FinalChecklistItemSpec(
    index: 3,
    en: 'Module clamp/tightness photo is clear.',
    hi: 'मॉड्यूल क्लैंप/कसाव की फोटो स्पष्ट है।',
  ),
  FinalChecklistItemSpec(
    index: 4,
    en: 'MC4 connector photos are clear.',
    hi: 'MC4 कनेक्टर की फोटो स्पष्ट है।',
  ),
  FinalChecklistItemSpec(
    index: 5,
    en: 'Panel/module serial number is readable.',
    hi: 'पैनल/मॉड्यूल का सीरियल नंबर पढ़ने योग्य है।',
  ),
  FinalChecklistItemSpec(
    index: 6,
    en: 'Inverter MC4, type & make sticker, 25 cm clearance, earthing and serial number photos are complete.',
    hi: 'इन्वर्टर MC4, मेक स्टिकर, 25 सेमी दूरी, अर्थिंग और सीरियल नंबर फोटो पूरे हैं।',
  ),
  FinalChecklistItemSpec(
    index: 7,
    en: 'Earth pit testing and earth pit connection photos are complete.',
    hi: 'अर्थ पिट टेस्टिंग और अर्थ पिट कनेक्शन फोटो पूरे हैं।',
  ),
  FinalChecklistItemSpec(
    index: 8,
    en: 'All 3 Lightning Arrester photos are complete.',
    hi: 'तीनों लाइटनिंग अरेस्टर (LA) फोटो पूरे हैं।',
  ),
  FinalChecklistItemSpec(
    index: 9,
    en: 'ACDB termination and SPD/earthing photos are complete.',
    hi: 'ACDB टर्मिनेशन और SPD/अर्थिंग फोटो पूरे हैं।',
  ),
  FinalChecklistItemSpec(
    index: 10,
    en: 'Data Logger installation and serial number are complete.',
    hi: 'डेटा लॉगर इंस्टॉलेशन और सीरियल नंबर पूरे हैं।',
  ),
  FinalChecklistItemSpec(
    index: 11,
    en: 'DCDB/AJB SPD earthing photo is complete.',
    hi: 'DCDB/AJB SPD अर्थिंग फोटो पूरा है।',
  ),
  FinalChecklistItemSpec(
    index: 12,
    en: 'Live location is enabled for applicable app submission.',
    hi: 'ऐप सबमिशन के लिए लाइव लोकेशन चालू है।',
  ),
  FinalChecklistItemSpec(
    index: 13,
    en: 'Every image has been verified before upload.',
    hi: 'अपलोड करने से पहले हर फोटो की जांच कर ली गई है।',
  ),
];
