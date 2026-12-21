<?php
declare(strict_types=1);

header('Content-Type: application/json');

ini_set('display_errors', '0');
error_reporting(E_ALL);

$input   = json_decode(file_get_contents('php://input'), true);
$rawMessage = trim((string) ($input['message'] ?? ''));

if ($rawMessage === '') {
    echo json_encode(['reply' => 'Please type a message.']);
    exit;
}

$message = strtolower($rawMessage);
$message = preg_replace('/[^\p{L}\p{N}\s]/u', '', $message); 

$services = [
    'grooming' => [
        'keywords' => ['groom', 'bath', 'paligo', 'gupit', 'trim', 'haircut', 'buhok'],
        'reply' => "✂️ Grooming Services:\n• Basic Grooming: PHP 350.00 – 550.00\n• Full Grooming: PHP 700.00 – 1,000.00\n\nRates vary based on pet size and coat condition. Would you like to book an appointment? 🐾"
    ],
    'kapon' => [
        'keywords' => ['kapon', 'castrat', 'neuter', 'spay', 'pipon'],
        'reply' => "🐾 Low-Cost Kapon: PHP 1,500.00\nIncludes the standard procedure. Please contact your nearest branch to schedule pre-op preparation for your pet!"
    ],
    'vaccine' => [
        'keywords' => ['vaccin', 'bakuna', 'shot', 'turok', 'immuniz', 'anti rabies'],
        'reply' => "💉 Vaccination Services:\n• Puppy Vaccination: PHP 650.00\nOur vets will recommend the proper vaccine schedule tailored to your pet's age and health history."
    ],
    'deworming' => [
        'keywords' => ['deworm', 'purga', 'worm', 'bulate'],
        'reply' => "💊 Deworming Rate: PHP 250.00\nRecommended every 3 to 6 months to keep your pet entirely parasite-free! 🐾"
    ],
    'consultation' => [
        'keywords' => ['consult', 'checkup', 'check up', 'tingin', 'exam', 'vet', 'doktor', 'sakit'],
        'reply' => "🩺 Consultation Fee: PHP 300.00\nBring your pet to any of our 3 branches for a thorough physical examination and wellness check-up!"
    ],
    'delivery' => [
        'keywords' => ['delivery', 'cesarean', 'cs', 'anak', 'manganak', 'labor', 'buntis', 'pregnant'],
        'reply' => "🍼 Delivery Procedures:\n• Cesarean / Normal Delivery: PHP 3,500.00\nPlease contact our clinic right away if your pet is currently in labor!"
    ],
    'ultrasound' => [
        'keywords' => ['ultrasound', 'scan', 'imaging'],
        'reply' => "🔬 Ultrasound Rate: PHP 800.00"
    ],
    'dental' => [
        'keywords' => ['dental', 'oral', 'teeth', 'cleaning', 'prophylaxis', 'ngipin', 'baho hininga'],
        'reply' => "🦷 Oral Prophylaxis (Dental Cleaning): PHP 600.00"
    ],
    'supplies' => [
        'keywords' => [
            'supplies', 'supply', 'product', 'products', 'item', 'items', 'food', 'accessories', 'vitamins', 
            'pet supplies', 'pagkain', 'gamit', 'appemed', 'atheimix', 'butaphan', 'calcitone', 'carbon pet training fee pads', 
            'cyclovet', 'dectoprid', 'derm care', 'doxicure', 'enerpro', 'forgrow', 'garden fresh', 'hermafervit', 
            'ketohex', 'maropiject', 'meloral', 'milk delight', 'neolin', 'oraldox', 'pet diaper', 'primal tab', 
            'dog leash', 'latex pet ball', 'pet bed', 'pet brush', 'pet cloth', 'poop bag', 'stainless pet bowl', 
            'tender cleansing', 'absorbent pads'
        ],
        'reply' => "🛍️ Pet Products & Supplies Available:\n"
                 . "• Medicines & Supplements: Appemed, Atheimix, Butaphan, Calcitone, Cyclovet, Dectoprid (Cats/Dogs), Derm Care, Doxicure, Enerpro, Forgrow Forte, Hermafervit, Ketohex (Shampoo/Soap), Maropiject, Meloral, Milk Delight, Neolin, Oraldox, Primal Tab\n"
                 . "• Care & Training: Carbon Training Pee Pads, Ultra Absorbent Pads, Pet Diapers (Male/Female), Poop Bag Dispenser, Garden Fresh & Clean Moisturizing, Tender Cleansing Conditioning\n"
                 . "• Accessories & Toys: SD Dog Leash, Latex Pet Balls (Blue/Orange), Rattan Pet Beds, Standard Pet Beds, Pet Brushes (Blue/Pink), SD Pet Cloth, Stainless Steel Pet Bowls 🐾"
    ],
    'lab' => [
        'keywords' => ['blood', 'cbc', 'fecal', 'poop', 'tae', 'dumi', 'skin', 'galis', 'scraping', 'progesterone', 'smear', 'test', 'laboratory'],
        'reply' => "🔬 Diagnostics & Laboratory Tests:\n• Blood Testing / CBC: PHP 500.00\n• Ultrasound / Progesterone Test: PHP 800.00 each\n• Skin Scraping / Smear Testing: PHP 350.00 each\n• Direct Fecal Smear: PHP 300.00"
    ]
];

$branchesInfo = "We have 3 branches ready to serve you:\n"
              . "📍 Vista Verde: 15 Residencia De Madrid St., Cainta Rizal | 📞 09493562101\n"
              . "📍 Angono: 27 Manila East Road, Angono Rizal | 📞 09568997522\n"
              . "📍 Taytay: 32 Rizal Ave San Isidro, Taytay Rizal | 📞 09218412552";

$hasKeyword = function(array $words) use ($message) {
    foreach ($words as $w) {
        if (mb_strpos($message, $w) !== false) {
            return true;
        }
    }
    return false;
};

// Evaluate specific actions FIRST before generic location words interfere
$isEmergencyIntent = $hasKeyword(['emergency', 'urgent', 'sick', 'dying', 'agad', 'lala', 'dumudugo']);
$isBookingIntent   = $hasKeyword(['book', 'appointment', 'reserve', 'paano mag book', 'saan mag book']);
$isHoursIntent     = $hasKeyword(['hour', 'open', 'close', 'schedule', 'time', 'when', 'oras', 'bukas']);
$isPriceIntent     = $hasKeyword(['how much', 'magkano', 'price', 'pricing', 'cost', 'fee', 'rate', 'kano', 'hm']);
$isLocationIntent  = $hasKeyword(['location', 'address', 'where', 'find', 'branch', 'saan']);
$isGreetingIntent  = $hasKeyword(['hi', 'hello', 'hey', 'kamusta', 'kumusta', 'good morning', 'good afternoon', 'good evening']);

$reply = null;

if ($isEmergencyIntent) {
    $reply = "🚨 EMERGENCY ASSISTANCE:\nIf your pet is in critical condition, please rush them or call your nearest branch immediately:\n📞 Vista Verde: 09493562101\n📞 Angono: 09568997522\n📞 Taytay: 09218412552";
} elseif ($isBookingIntent) {
    $reply = "📅 To book an appointment, simply click the 'Book now' button on your dashboard or head over to the 'Appointments' tab in the sidebar!";
} elseif ($isHoursIntent) {
    $reply = "🕘 We are open Monday to Sunday, 8:00 AM – 5:00 PM across all our branches!";
} elseif ($isLocationIntent) {
    $reply = $branchesInfo;
} elseif ($isGreetingIntent && strlen($message) < 15) {
    $reply = "Hello! Welcome to Spoiled Pets! 🐾 How can I help you and your fur baby today? You can ask about our services, products, prices, clinic hours, or branches! 😊";
} else {
    $matchedServiceReply = null;
    $matchedAnyService = false;

    foreach ($services as $data) {
        foreach ($data['keywords'] as $kw) {
            if (mb_strpos($message, $kw) !== false) {
                $matchedAnyService = true;
                $matchedServiceReply = $data['reply'];
                break 2;
            }
        }
    }

    if ($matchedAnyService) {
        $reply = $matchedServiceReply;
    } elseif ($isPriceIntent || mb_strpos($message, 'price list') !== false || mb_strpos($message, 'listahan') !== false) {
        $reply = "💰 Spoiled Pets Official Price List:\n\n"
               . "• Consultation: PHP 300.00\n"
               . "• Basic Grooming: PHP 350.00 – 550.00\n"
               . "• Full Grooming: PHP 700.00 – 1,000.00\n"
               . "• Puppy Vaccination: PHP 650.00\n"
               . "• Deworming: PHP 250.00\n"
               . "• Oral Prophylaxis: PHP 600.00\n"
               . "• Low-Cost Kapon: PHP 1,500.00\n"
               . "• Cesarean / Delivery: PHP 3,500.00\n"
               . "• Lab Tests & Diagnostics: PHP 300.00 – 800.00";
    }
}

if ($reply === null) {
    $reply = "I'd love to help you with that! Try asking about our services, product supplies (medicines, pet food, accessories), prices, branch locations, or clinic hours. 🐾\n\n" . $branchesInfo;
}

echo json_encode(['reply' => $reply]);