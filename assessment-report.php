<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('location: login');
    exit();
}

include 'database.php';
include 'methods.php';

require_once 'phpmailer/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$config = require __DIR__ . '/inc/config.php';

$user_id = $_SESSION['user_id'];

$progress_check = checkUserProgress($pdo, $user_id);

// Fetch user data
$sql_user = "SELECT * FROM user WHERE id = :user_id";
$stmt_user = $pdo->prepare($sql_user);
$stmt_user->execute(['user_id' => $user_id]);
$user = $stmt_user->fetch();

$full_name = $user->full_name ?? '';
$words = explode(" ", $full_name);

$initials = "";
foreach ($words as $word) {
    if (!empty($word)) {
        $initials .= strtoupper($word[0]);
    }
}

$sql_package = "SELECT o.package_type
FROM user u
JOIN subscribe s ON u.id = s.user_id
JOIN access_token a ON s.token = a.access_code
JOIN orders o ON a.order_id = o.id
WHERE u.id = :user_id 
  AND o.status = 'paid'
LIMIT 1;";
$stmt_package = $pdo->prepare($sql_package);
$stmt_package->execute(['user_id' => $user_id]);
$package_type_row = $stmt_package->fetch();

$school_package_type = $package_type_row ? $package_type_row->package_type : null;

$student_sql = "SELECT package_type FROM student_order WHERE user_id = :user_id";
$stmt_student_package = $pdo->prepare($student_sql);
$stmt_student_package->execute(['user_id' => $user_id]);
$student_package_type_row = $stmt_student_package->fetch();

$admin_sql = "SELECT package_type FROM admin_token";
$stmt_admin_package = $pdo->prepare($admin_sql);
$stmt_admin_package->execute();
$admin_package_type_row = $stmt_admin_package->fetch();

$student_package_type = $student_package_type_row ? $student_package_type_row->package_type : null;
$admin_package_type = $admin_package_type_row ? $admin_package_type_row->package_type : null;

$package_type = $school_package_type ?? $student_package_type ?? $admin_package_type;

$package_type = strtolower($package_type);

$access = [
    'free' => [
        'home.php',
        'upgrade-plan.php',
        'activity-two/page-one.php',
        'option-one-report-form.php'
    ],
    'basic' => [
        'home.php',
        'upgrade-plan.php',
        'activity-one/page-one.php',
        'activity-two/page-one.php',
        'activity-three/page-one.php',
        'activity-four/page-one.php',
        'option-one-report-form.php',
        'assessment-report.php'
    ],
    'standard' => [
        'home.php',
        'activity-one/page-one.php',
        'upgrade-plan.php',
        'activity-two/page-one.php',
        'activity-three/page-one.php',
        'activity-four/page-one.php',
        'option-one-report-form.php',
        'assessment-report.php',
        'testfile.php',
    ],
    'premium' => [
        'home.php',
        'activity-one/page-one.php',
        'activity-two/page-one.php',
        'activity-three/page-one.php',
        'activity-four/page-one.php',
        'option-one-report-form.php',
        'assessment-report.php',
        'profiling-form.php',
        'testfile.php',
    ]
];

$menus = [
    ['label' => 'Dashboard', 'icon' => 'fas fa-tachometer-alt', 'href' => 'home'],
    ['label' => 'Dominant Multiple intelligence', 'icon' => 'fas fa-chart-bar', 'href' => 'activity-one/page-one'],
    ['label' => 'Personality Type', 'icon' => 'fas fa-book', 'href' => 'activity-two/page-one'],
    ['label' => 'Career Interest', 'icon' => 'fas fa-graduation-cap', 'href' => 'activity-three/page-one'],
    ['label' => 'Career Values', 'icon' => 'fas fa-star', 'href' => 'activity-four/page-one'],
    ['label' => 'Upgrade Plan', 'icon' => 'fas fa-crown', 'href' => 'upgrade-plan'],
    ['label' => 'Assessment Report', 'icon' => 'fas fa-user', 'href' => 'assessment-report'],
    ['label' => 'Generate Report', 'icon' => 'fas fa-file-alt', 'href' => 'option-one-report-form'],
    ['label' => 'Career Profiling', 'icon' => 'fas fa-chart-line', 'href' => 'profiling-form'],
];

// 1. Get the current path (e.g., activity-one/page-five)
$request_path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$current_page = trim($request_path, '/');

// 2. Get the "category" (the part before the first slash)
// For "activity-one/page-five", $current_category is "activity-one"
$current_category = explode('/', $current_page)[0];

$allowed_pages = $access[$package_type] ?? [];
$has_access = false;

// 3. Check if the current page or its parent category is allowed
foreach ($allowed_pages as $allowed) {
    // If the allowed path starts with the current category, grant access
    // This means "activity-one/page-one" in your array allows EVERYTHING in "activity-one/"
    if (strpos($allowed, $current_category) === 0 || $current_page === $allowed) {
        $has_access = true;
        break;
    }
}

// 4. Special exception for home
if ($current_page === 'home' || $current_page === '') {
    $has_access = true;
}

// 5. Execute Redirect
if (!$has_access) {
    header("Location: home");
    exit;
}

require_once 'inc/result-one.php';
require_once 'inc/result-two.php';
require_once 'inc/result-three.php';
require_once 'inc/result-four.php';

// ====================
// 1. MULTIPLE INTELLIGENCE DATA
// ====================
$sql_activity_one = 'SELECT * FROM activity_one WHERE user_id = :user_id ORDER BY average DESC LIMIT 5';
$stmt_activity_one = $pdo->prepare($sql_activity_one);
$stmt_activity_one->execute(['user_id' => $user_id]);
$activity_one = $stmt_activity_one->fetchAll();

// Multiple Intelligence detailed explanations
$mi_explanations = [
    'Verbal-Linguistic' => [
        'description' => 'You have well-developed verbal skills and sensitivity to the sounds, meanings, and rhythms of words.',
        'strengths' => ['Reading', 'Writing', 'Storytelling', 'Vocabulary', 'Debating'],
        'careers' => ['Writer', 'Journalist', 'Lawyer', 'Teacher', 'Translator']
    ],
    'Logical-Mathematical' => [
        'description' => 'You think conceptually and abstractly, with capacity to discern logical or numerical patterns.',
        'strengths' => ['Problem-solving', 'Pattern recognition', 'Logical reasoning', 'Mathematical operations'],
        'careers' => ['Scientist', 'Mathematician', 'Engineer', 'Computer Programmer', 'Accountant']
    ],
    'Visual-Spatial' => [
        'description' => 'You have the capacity to think in images and pictures, to visualize accurately and abstractly.',
        'strengths' => ['Visual arts', 'Navigation', 'Map reading', 'Interpreting charts/graphs', 'Spatial reasoning'],
        'careers' => ['Architect', 'Artist', 'Engineer', 'Photographer', 'Pilot']
    ],
    'Bodily-Kinesthetic' => [
        'description' => 'You have expertise in using your body to express ideas and feelings, and to solve problems.',
        'strengths' => ['Dancing', 'Sports', 'Physical coordination', 'Hands-on learning', 'Crafting'],
        'careers' => ['Athlete', 'Dancer', 'Surgeon', 'Craftsman', 'Physical Therapist']
    ],
    'Musical' => [
        'description' => 'You have the ability to produce and appreciate rhythm, pitch, and timbre.',
        'strengths' => ['Singing', 'Playing instruments', 'Composing music', 'Rhythm recognition', 'Music theory'],
        'careers' => ['Musician', 'Composer', 'Music Teacher', 'Sound Engineer', 'Conductor']
    ],
    'Interpersonal' => [
        'description' => 'You have the capacity to detect and respond appropriately to the moods, motivations, and desires of others.',
        'strengths' => ['Communication', 'Empathy', 'Teamwork', 'Conflict resolution', 'Social skills'],
        'careers' => ['Counselor', 'Salesperson', 'Politician', 'Teacher', 'Manager']
    ],
    'Intrapersonal' => [
        'description' => 'You have the capacity to understand yourself, your thoughts and feelings, and to use such knowledge in planning and directioning your life.',
        'strengths' => ['Self-awareness', 'Goal setting', 'Personal reflection', 'Emotional intelligence', 'Independence'],
        'careers' => ['Philosopher', 'Writer', 'Therapist', 'Researcher', 'Entrepreneur']
    ],
    'Naturalistic' => [
        'description' => 'You have expertise in the recognition and classification of the numerous species of your environment.',
        'strengths' => ['Nature observation', 'Animal care', 'Plant cultivation', 'Environmental awareness', 'Classification'],
        'careers' => ['Biologist', 'Environmentalist', 'Farmer', 'Geologist', 'Veterinarian']
    ]
];

// Prepare MI data for display
$mi_display_data = [];
$counter = 0;
$colorPalette = ['#EF4444', '#3B82F6', '#10B981', '#F59E0B', '#8B5CF6'];
foreach ($activity_one as $row) {
    if ($counter >= 5)
        break;
    $percentage = ($row->average / 4) * 100;

    // Get explanations for this intelligence
    $mi_name = $row->title;
    $explanation = $mi_explanations[$mi_name] ?? [
        'description' => 'This intelligence type represents unique cognitive abilities.',
        'strengths' => ['Analytical thinking', 'Creative problem-solving'],
        'careers' => ['Various professional fields']
    ];

    $mi_display_data[] = [
        'title' => $mi_name,
        'average' => number_format($row->average, 2),
        'percentage' => number_format($percentage, 1),
        'rank' => $counter + 1,
        'color' => $colorPalette[$counter],
        'description' => $explanation['description'],
        'strengths' => $explanation['strengths'],
        'careers' => $explanation['careers']
    ];
    $counter++;
}

// Prepare MI data for AI
$mi_titles = [];
$mi_averages = [];
$counter = 0;
foreach ($activity_one as $row) {
    if ($counter >= 5)
        break;
    $mi_titles[] = $row->title;
    $mi_averages[] = $row->average;
    $counter++;
}

// ====================
// 2. PERSONALITY TYPE DATA
// ====================
// Fetch personality scores
$sql_one = "SELECT SUM(q1 = 'A') + SUM(q2 = 'A') + SUM(q3 = 'A') + SUM(q4 = 'A') + SUM(q5 = 'A') + SUM(q6 = 'A') AS total_A,
                   SUM(q1 = 'B') + SUM(q2 = 'B') + SUM(q3 = 'B') + SUM(q4 = 'B') + SUM(q5 = 'B') + SUM(q6 = 'B') AS total_B
            FROM page_two WHERE user_id = :id";
$stmt_one = $pdo->prepare($sql_one);
$stmt_one->execute(['id' => $user_id]);
$row_one = $stmt_one->fetch();

$total_one_A = $row_one->total_A ?? 0;
$total_one_B = $row_one->total_B ?? 0;
$a_or_b_one = ($total_one_A >= $total_one_B) ? 'A' : 'B';
$percentage_one_A = ($total_one_A / 6) * 100;
$percentage_one_B = ($total_one_B / 6) * 100;

$sql_two = "SELECT SUM(q1 = 'A') + SUM(q2 = 'A') + SUM(q3 = 'A') + SUM(q4 = 'A') + SUM(q5 = 'A') + SUM(q6 = 'A') AS total_A,
                   SUM(q1 = 'B') + SUM(q2 = 'B') + SUM(q3 = 'B') + SUM(q4 = 'B') + SUM(q5 = 'B') + SUM(q6 = 'B') AS total_B
            FROM page_three WHERE user_id = :id";
$stmt_two = $pdo->prepare($sql_two);
$stmt_two->execute(['id' => $user_id]);
$row_two = $stmt_two->fetch();

$total_two_A = $row_two->total_A ?? 0;
$total_two_B = $row_two->total_B ?? 0;
$a_or_b_two = ($total_two_A >= $total_two_B) ? 'A' : 'B';
$percentage_two_A = ($total_two_A / 6) * 100;
$percentage_two_B = ($total_two_B / 6) * 100;

$sql_three = "SELECT SUM(q1 = 'A') + SUM(q2 = 'A') + SUM(q3 = 'A') + SUM(q4 = 'A') + SUM(q5 = 'A') + SUM(q6 = 'A') AS total_A,
                     SUM(q1 = 'B') + SUM(q2 = 'B') + SUM(q3 = 'B') + SUM(q4 = 'B') + SUM(q5 = 'B') + SUM(q6 = 'B') AS total_B
              FROM page_four WHERE user_id = :id";
$stmt_three = $pdo->prepare($sql_three);
$stmt_three->execute(['id' => $user_id]);
$row_three = $stmt_three->fetch();

$total_three_A = $row_three->total_A ?? 0;
$total_three_B = $row_three->total_B ?? 0;
$a_or_b_three = ($total_three_A >= $total_three_B) ? 'A' : 'B';
$percentage_three_A = ($total_three_A / 6) * 100;
$percentage_three_B = ($total_three_B / 6) * 100;

$sql_four = "SELECT SUM(q1 = 'A') + SUM(q2 = 'A') + SUM(q3 = 'A') + SUM(q4 = 'A') + SUM(q5 = 'A') + SUM(q6 = 'A') + SUM(q7 = 'A') + SUM(q8 = 'A') AS total_A,
                    SUM(q1 = 'B') + SUM(q2 = 'B') + SUM(q3 = 'B') + SUM(q4 = 'B') + SUM(q5 = 'B') + SUM(q6 = 'B') + SUM(q7 = 'B') + SUM(q8 = 'B') AS total_B
             FROM page_five WHERE user_id = :id";
$stmt_four = $pdo->prepare($sql_four);
$stmt_four->execute(['id' => $user_id]);
$row_four = $stmt_four->fetch();

$total_four_A = $row_four->total_A ?? 0;
$total_four_B = $row_four->total_B ?? 0;
$a_or_b_four = ($total_four_A >= $total_four_B) ? 'A' : 'B';
$percentage_four_A = ($total_four_A / 8) * 100;
$percentage_four_B = ($total_four_B / 8) * 100;

// Get personality type
$sql_personality = "SELECT * FROM user WHERE id = :id";
$stmt_personality = $pdo->prepare($sql_personality);
$stmt_personality->execute(['id' => $user_id]);
$row_personality = $stmt_personality->fetch();

$personality_type = $row_personality->p_1 . $row_personality->p_2 . $row_personality->p_3 . $row_personality->p_4;

// Personality type detailed information
$personality_details = [
    'INTJ' => [
        'about' => 'INTJs are strategic thinkers with a plan for everything. You enjoy theoretical and abstract concepts and value intelligence and competence.',
        'strengths' => ['Strategic planning', 'Independent thinking', 'Determination', 'Open-mindedness', 'High standards'],
        'weaknesses' => ['Overly analytical', 'Perfectionistic', 'Socially insensitive', 'Arrogant', 'Loathe highly structured environments'],
        'traits' => ['You see the big picture and plan for the future', 'Value competence and efficiency in yourself and others', 'Have high standards and expectations', 'Prefer working alone or with competent people']
    ],
    'ENTJ' => [
        'about' => 'ENTJs are born leaders who love to take charge. You are charismatic, confident, and excel at strategic planning and organization.',
        'strengths' => ['Efficient', 'Energetic', 'Self-confident', 'Strong-willed', 'Strategic thinkers'],
        'weaknesses' => ['Stubborn and dominant', 'Intolerant', 'Impatient', 'Aggressive', 'Poor handling of emotions'],
        'traits' => ['Natural leaders who enjoy being in charge', 'Excel at long-term planning and goal setting', 'Value competence and efficiency', 'Direct and assertive in communication']
    ],
    'INTP' => [
        'about' => 'INTPs are philosophical innovators, fascinated by logical analysis, systems, and design. You are preoccupied with theory and search for the universal law behind everything.',
        'strengths' => ['Analytical', 'Original', 'Open-minded', 'Objective', 'Honest and straightforward'],
        'weaknesses' => ['Insensitive', 'Absent-minded', 'Condescending', 'Loathe rules and guidelines', 'Second-guess themselves'],
        'traits' => ['Love exploring theories and abstract concepts', 'Value knowledge and competence above all else', 'Independent and enjoy solving complex problems', 'May appear detached or aloof to others']
    ],
    'ENTP' => [
        'about' => 'ENTPs are inspired innovators, motivated to find new solutions to intellectually challenging problems. You are curious, clever, and seek to understand the people, systems, and principles around you.',
        'strengths' => ['Knowledgeable', 'Quick thinkers', 'Original', 'Excellent brainstormers', 'Charismatic'],
        'weaknesses' => ['Very argumentative', 'Insensitive', 'Intolerant', 'Can find it difficult to focus', 'Dislike practical matters'],
        'traits' => ['Enjoy intellectual debates and challenging ideas', 'See patterns and connections others miss', 'Bored by routine and prefer novelty', 'Skilled at understanding complex systems']
    ],
    'INFJ' => [
        'about' => 'INFJs are creative nurturers with a strong sense of personal integrity and a drive to help others realize their potential. You have a talent for helping others with personal growth.',
        'strengths' => ['Creative', 'Insightful', 'Principled', 'Passionate', 'Altruistic'],
        'weaknesses' => ['Sensitive to criticism', 'Reluctant to open up', 'Perfectionistic', 'Avoids ordinary matters', 'Can burn out easily'],
        'traits' => ['Have deep concern for others\' well-being', 'Value authenticity and meaningful connections', 'See potential in people and situations', 'Prefer working behind the scenes']
    ],
    'ENFJ' => [
        'about' => 'ENFJs are charismatic leaders who are genuinely interested in others and skilled at bringing out the best in people. You are tolerant, reliable, and have outstanding people skills.',
        'strengths' => ['Tolerant', 'Reliable', 'Charismatic', 'Natural leaders', 'Empathetic'],
        'weaknesses' => ['Overly idealistic', 'Too selfless', 'Too sensitive', 'Fluctuating self-esteem', 'Struggle with tough decisions'],
        'traits' => ['Excel at motivating and inspiring others', 'Value harmony and positive relationships', 'Natural mentors and coaches', 'Skilled at understanding group dynamics']
    ],
    'INFP' => [
        'about' => 'INFPs are poetic, kind, and altruistic people, always eager to help a good cause. You are guided by your core values and beliefs and want to make the world a better place.',
        'strengths' => ['Idealistic', 'Empathetic', 'Creative', 'Passionate', 'Altruistic'],
        'weaknesses' => ['Unrealistic', 'Self-isolating', 'Unfocused', 'Emotionally vulnerable', 'Struggle with practicality'],
        'traits' => ['Guided by strong personal values and ethics', 'Seek meaning and purpose in everything', 'Highly empathetic and sensitive to others\' feelings', 'Prefer working in environments that align with their values']
    ],
    'ENFP' => [
        'about' => 'ENFPs are enthusiastic, creative, and sociable free spirits who can always find a reason to smile. You are spontaneous, energetic, and enjoy being around other people.',
        'strengths' => ['Curious', 'Perceptive', 'Energetic', 'Excellent communicators', 'Very popular'],
        'weaknesses' => ['Poor practical skills', 'Find it difficult to focus', 'Overthink things', 'Get stressed easily', 'Highly emotional'],
        'traits' => ['Love exploring new ideas and possibilities', 'Value personal freedom and authenticity', 'Skilled at connecting with diverse people', 'Energized by social interaction']
    ],
    'ISTJ' => [
        'about' => 'ISTJs are practical and fact-minded individuals, whose reliability cannot be doubted. You are responsible, loyal, and traditional, valuing order, organization, and stability.',
        'strengths' => ['Honest and direct', 'Strong-willed', 'Dutiful', 'Very responsible', 'Calm and practical'],
        'weaknesses' => ['Stubborn', 'Insensitive', 'Always by the book', 'Judgmental', 'Often blame themselves'],
        'traits' => ['Value tradition, order, and established procedures', 'Highly dependable and responsible', 'Prefer concrete facts over abstract theories', 'Excel at creating and maintaining systems']
    ],
    'ESTJ' => [
        'about' => 'ESTJs are excellent administrators, unsurpassed at managing things - or people. You are dedicated, honest, and enjoy bringing order and structure to their environments.',
        'strengths' => ['Dedicated', 'Strong-willed', 'Direct and honest', 'Loyal, patient and reliable', 'Excellent organizers'],
        'weaknesses' => ['Inflexible and stubborn', 'Uncomfortable with unconventional situations', 'Judgmental', 'Too focused on social status', 'Difficulty relaxing'],
        'traits' => ['Natural leaders who excel at organizing people and projects', 'Value competence, efficiency, and results', 'Prefer clear rules and established procedures', 'Direct and straightforward in communication']
    ],
    'ISFJ' => [
        'about' => 'ISFJs are very dedicated and warm protectors, always ready to defend their loved ones. You are reliable, patient, and have a talent for practical matters.',
        'strengths' => ['Supportive', 'Reliable', 'Patient', 'Imaginative', 'Observant'],
        'weaknesses' => ['Shy and humble', 'Take things too personally', 'Reluctant to change', 'Overload themselves', 'Too altruistic'],
        'traits' => ['Deeply committed to helping and protecting others', 'Value tradition, stability, and security', 'Excellent at remembering details about people', 'Prefer working behind the scenes']
    ],
    'ESFJ' => [
        'about' => 'ESFJs are conscientious helpers, sensitive to the needs of others and energetically dedicated to their responsibilities. You are sociable, caring, and popular.',
        'strengths' => ['Strong practical skills', 'Very loyal', 'Sensitive and warm', 'Good at connecting with others', 'Always supportive'],
        'weaknesses' => ['Too needy', 'Very sensitive', 'Reluctant to innovate or improvise', 'Worried about their social status', 'Conflict-averse'],
        'traits' => ['Excel at creating harmony in groups', 'Value social connections and community', 'Natural hosts who enjoy caring for others', 'Prefer clear social roles and expectations']
    ],
    'ISTP' => [
        'about' => 'ISTPs are bold and practical experimenters, masters of all kinds of tools. You are tolerant, flexible, and enjoy understanding how things work through hands-on exploration.',
        'strengths' => ['Optimistic and energetic', 'Creative', 'Great in a crisis', 'Relaxed', 'Excellent observers'],
        'weaknesses' => ['Stubborn', 'Insensitive', 'Private and reserved', 'Easily bored', 'Dislike commitment'],
        'traits' => ['Excel at hands-on problem solving', 'Prefer action over theory', 'Independent and self-directed', 'Skilled at understanding how things work']
    ],
    'ESTP' => [
        'about' => 'ESTPs are smart, energetic, and very perceptive people who truly enjoy living on the edge. You are spontaneous, active, and excellent at reading other people.',
        'strengths' => ['Bold', 'Rational and practical', 'Original', 'Perceptive', 'Direct'],
        'weaknesses' => ['Insensitive', 'Impatient', 'Risk-prone', 'Unstructured', 'May miss the bigger picture'],
        'traits' => ['Thrive in fast-paced, action-oriented environments', 'Excellent at reading immediate situations', 'Prefer practical solutions over theoretical ones', 'Enjoy being the center of attention']
    ],
    'ISFP' => [
        'about' => 'ISFPs are flexible and charming artists, always ready to explore and experience something new. You are true artists who enjoy beauty and seek to create it in their surroundings.',
        'strengths' => ['Charming', 'Sensitive to others', 'Imaginative', 'Passionate', 'Curious'],
        'weaknesses' => ['Too competitive', 'Unpredictable', 'Easily stressed', 'Independent to a fault', 'Fluctuating self-esteem'],
        'traits' => ['Value personal freedom and self-expression', 'Highly attuned to aesthetics and sensory experiences', 'Prefer hands-on, creative activities', 'Private about their inner world']
    ],
    'ESFP' => [
        'about' => 'ESFPs are spontaneous, energetic, and enthusiastic people who love life, people, and material comforts. You are the ultimate entertainers who love being the center of attention.',
        'strengths' => ['Bold', 'Original', 'Excellent observers', 'Practical', 'Excellent people skills'],
        'weaknesses' => ['Sensitive', 'Poor long-term planners', 'Easily bored', 'Often neglect their duties', 'Find it difficult to make tough decisions'],
        'traits' => ['Live in the moment and enjoy sensory experiences', 'Excel at entertaining and engaging others', 'Value spontaneity and flexibility', 'Skilled at reading social situations']
    ]
];

// Personality type nicknames
$type_nicknames = [
    'INTJ' => ['The Architect', 'Strategic, innovative, independent thinkers'],
    'ENTJ' => ['The Commander', 'Natural-born leaders, strategic planners'],
    'INTP' => ['The Logician', 'Innovative inventors, love theory and logic'],
    'ENTP' => ['The Debater', 'Smart and curious thinkers, love challenges'],
    'INFJ' => ['The Advocate', 'Idealistic, organized, insightful'],
    'ENFJ' => ['The Protagonist', 'Charismatic leaders, inspire others'],
    'INFP' => ['The Mediator', 'Idealistic, seek harmony and meaning'],
    'ENFP' => ['The Campaigner', 'Enthusiastic, creative, sociable'],
    'ISTJ' => ['The Logistician', 'Practical, fact-minded, reliable'],
    'ESTJ' => ['The Executive', 'Excellent organizers, traditional'],
    'ISFJ' => ['The Defender', 'Protective, warm, responsible'],
    'ESFJ' => ['The Consul', 'Caring, social, popular'],
    'ISTP' => ['The Virtuoso', 'Bold, practical experimenters'],
    'ESTP' => ['The Entrepreneur', 'Smart, energetic, perceptive'],
    'ISFP' => ['The Adventurer', 'Flexible, charming, artistic'],
    'ESFP' => ['The Entertainer', 'Spontaneous, energetic, enthusiastic']
];

// Get personality details for the user's type
$personality_info = $personality_details[$personality_type] ?? [
    'about' => 'Your personality type represents unique patterns of thinking, feeling, and behaving.',
    'strengths' => ['Analytical thinking', 'Creative problem-solving', 'Reliability'],
    'weaknesses' => ['May be overly critical', 'Can be perfectionistic'],
    'traits' => ['You have a unique blend of personality characteristics']
];

// Personality traits
$traits = [];
if ($row_personality->p_1 == 'E') {
    $traits[] = "Extraverted (E): You are energized by social interaction and external stimulation. You tend to think out loud, enjoy being in groups, and prefer to broaden your social connections. Your focus is often directed outward toward people and activities.";
} else {
    $traits[] = "Introverted (I): You are energized by solitude and internal reflection. You prefer deep conversations with close friends over small talk with many, need time alone to recharge, and often think carefully before speaking. Your focus is often directed inward toward ideas and impressions.";
}

// S/N Traits
if ($row_personality->p_2 == 'S') {
    $traits[] = "Sensing (S): You focus on concrete, tangible information gathered through your five senses. You prefer practical, step-by-step approaches, value real-world experience, and pay attention to present facts and details. You trust what is certain and proven.";
} else {
    $traits[] = "Intuitive (N): You focus on patterns, connections, and future possibilities. You enjoy abstract thinking, theoretical concepts, and imagining 'what could be.' You tend to read between the lines, trust your instincts, and may overlook specific details in favor of the big picture.";
}

// T/F Traits
if ($row_personality->p_3 == 'T') {
    $traits[] = "Thinking (T): You prioritize logical consistency and objective criteria in decision-making. You value truth over tact, analyze problems systematically, and strive for fairness based on principles rather than personal circumstances. You may seem detached when focusing on logical analysis.";
} else {
    $traits[] = "Feeling (F): You prioritize personal values and harmonious relationships in decision-making. You consider how choices affect people, value empathy and compassion, and strive for consensus and understanding. You seek to appreciate others and create positive atmospheres.";
}

// J/P Traits
if ($row_personality->p_4 == 'J') {
    $traits[] = "Judging (J): You prefer structure, organization, and settled decisions. You like to plan ahead, meet deadlines, and bring closure to projects. You feel more comfortable when things are decided and enjoy having a clear sense of direction and control.";
} else {
    $traits[] = "Perceiving (P): You prefer flexibility, spontaneity, and keeping options open. You adapt well to changing circumstances, enjoy discovering things as you go, and may postpone decisions to gather more information. You feel constrained by too much structure or premature planning.";
}

// Dominant traits with percentages
$dominant_traits = [
    "E/I" => [
        "letter" => ($a_or_b_one == 'A') ? 'E' : 'I',
        "percentage" => ($a_or_b_one == 'A') ? $percentage_one_A : $percentage_one_B,
        "description" => ($a_or_b_one == 'A') ? "Extraverted" : "Introverted"
    ],
    "S/N" => [
        "letter" => ($a_or_b_two == 'A') ? 'S' : 'N',
        "percentage" => ($a_or_b_two == 'A') ? $percentage_two_A : $percentage_two_B,
        "description" => ($a_or_b_two == 'A') ? "Sensing" : "Intuitive"
    ],
    "T/F" => [
        "letter" => ($a_or_b_three == 'A') ? 'T' : 'F',
        "percentage" => ($a_or_b_three == 'A') ? $percentage_three_A : $percentage_three_B,
        "description" => ($a_or_b_three == 'A') ? "Thinking" : "Feeling"
    ],
    "J/P" => [
        "letter" => ($a_or_b_four == 'A') ? 'J' : 'P',
        "percentage" => ($a_or_b_four == 'A') ? $percentage_four_A : $percentage_four_B,
        "description" => ($a_or_b_four == 'A') ? "Judging" : "Perceiving"
    ]
];

// Letter data for display
$letter_data = [
    '1' => [
        'E' => ['Extraversion', 'Outward-focused, energized by people and action', $percentage_one_A, $percentage_one_B],
        'I' => ['Introversion', 'Inward-focused, energized by ideas and reflection', $percentage_one_B, $percentage_one_A]
    ],
    '2' => [
        'S' => ['Sensing', 'Focus on facts, details, and present reality', $percentage_two_A, $percentage_two_B],
        'N' => ['Intuition', 'Focus on patterns, possibilities, and future', $percentage_two_B, $percentage_two_A]
    ],
    '3' => [
        'T' => ['Thinking', 'Decisions based on logic and objectivity', $percentage_three_A, $percentage_three_B],
        'F' => ['Feeling', 'Decisions based on values and harmony', $percentage_three_B, $percentage_three_A]
    ],
    '4' => [
        'J' => ['Judging', 'Prefer structure, planning, and closure', $percentage_four_A, $percentage_four_B],
        'P' => ['Perceiving', 'Prefer flexibility, spontaneity, and openness', $percentage_four_B, $percentage_four_A]
    ]
];

// ====================
// 3. CAREER INTEREST (HOLLAND CODES) DATA
// ====================
$sql_holland_codes = 'SELECT * FROM activity_three WHERE user_id = :user_id ORDER BY average DESC LIMIT 3';
$stmt_holland_codes = $pdo->prepare($sql_holland_codes);
$stmt_holland_codes->execute(['user_id' => $user_id]);
$holland_codes = $stmt_holland_codes->fetchAll();

// Prepare Holland Codes data for display
$holland_display_data = [];
$holland_titles = [];
$holland_names = [];
$counter = 0;
foreach ($holland_codes as $row) {
    $code_info = getHollandCodeInfo($row->title ?? '');
    $percentage = (($row->average ?? 0) / 5) * 100;

    $holland_display_data[] = [
        'code' => $code_info['code'],
        'name' => $code_info['name'],
        'description' => $code_info['description'],
        'average' => number_format($row->average ?? 0, 2),
        'percentage' => number_format($percentage, 1),
        'rank' => $counter + 1
    ];

    $holland_titles[] = $code_info['code'] . " - " . $code_info['name'] . " (Score: " . number_format($row->average ?? 0, 2) . "/5)";
    $holland_names[] = $code_info['name'];
    $counter++;
}

// ====================
// 4. CAREER VALUES DATA
// ====================
$sql_cv = 'SELECT * FROM activity_four WHERE user_id = :user_id ORDER BY average DESC LIMIT 5';
$stmt_cv = $pdo->prepare($sql_cv);
$stmt_cv->execute(['user_id' => $user_id]);
$rows_cv = $stmt_cv->fetchAll();

// Prepare Career Values data for display
$values_display_data = [];
$value_titles = [];
$counter = 0;
$cv_colors = ['#EF4444', '#3B82F6', '#10B981', '#F59E0B', '#8B5CF6'];
foreach ($rows_cv as $row) {
    $percentage = ($row->average / 4) * 100;
    $formatted_title = ucwords(str_replace('_', ' ', $row->title));

    $values_display_data[] = [
        'title' => $formatted_title,
        'original_title' => $row->title,
        'average' => number_format($row->average, 2),
        'percentage' => number_format($percentage, 1),
        'rank' => $counter + 1,
        'color' => $cv_colors[$counter]
    ];

    if ($counter < 5) {
        $value_titles[] = $row->title . " (Score: " . number_format($row->average, 2) . "/4)";
    }
    $counter++;
}

// ====================
// 5. SELECTED COURSES DATA
// ====================
$sql_selected = 'SELECT * FROM selected_courses WHERE user_id = :user_id';
$stmt_selected = $pdo->prepare($sql_selected);
$stmt_selected->execute(['user_id' => $user_id]);
$rows_selected = $stmt_selected->fetchAll();

// Prepare Courses data using only existing variables
$course_names = [];

$course_names[0] = "Multiple Intelligences: ";
$course_names[1] = " Personality Type: ";
$course_names[2] = "Career Interest (RIASEC): ";

foreach ($rows_selected as $course) {
    if ($course->activity_number == 1) {
        $course_names[0] .= $course->courses . ' - ';
    } elseif ($course->activity_number == 2) {
        $course_names[1] .= $course->courses . ' - ';
    } elseif ($course->activity_number == 3) {
        $course_names[2] .= $course->courses . ' - ';
    }
}

// Clean up the trailing dashes at the end of each string
$course_names[0] = rtrim($course_names[0], ' -');
$course_names[1] = rtrim($course_names[1], ' -');
$course_names[2] = rtrim($course_names[2], ' -');


$course_names_str = implode(", ", $course_names);

$careers_db = $course_names_str . "\n\n";

// ====================
// 6. AI CAREER RECOMMENDATIONS - LIVE FETCH
// ====================
$apiKey = $config['api_key'];

// Prepare user profile for AI
$user_profile = [
    'mi_titles' => $mi_titles,
    'mi_averages' => $mi_averages,
    'personality_type' => $personality_type,
    'personality_nickname' => isset($type_nicknames[$personality_type]) ? $type_nicknames[$personality_type][0] : '',
    'traits' => $traits,
    'holland_titles' => $holland_titles,
    'value_titles' => $value_titles,
    'course_names' => $course_names
];

$mi_details = '';
foreach ($user_profile['mi_titles'] as $index => $mi) {
    $mi_details .= "- " . $mi . " (Score: " . $user_profile['mi_averages'][$index] . "/4)\n";
}

$mi_careers = '';

foreach ($rows_selected as $course) {
    if ($course->activity_number == 1) {
        $mi_careers .= $course->courses . ' - ';
    }
}

$personality_careers = '';
foreach ($rows_selected as $course) {
    if ($course->activity_number == 2) {
        $personality_careers .= $course->courses . ' - ';
    }
}

$holland_careers = '';
foreach ($rows_selected as $course) {
    if ($course->activity_number == 3) {
        $holland_careers .= $course->courses . ' - ';
    }
}

$values_details = "- " . implode("\n- ", $user_profile['value_titles'] ?? []);


$content = "Comprehensive Career Assessment Report\n";
$content .= "\nI am " . $full_name . ", a senior secondary student in Nigeria. 
    I have completed four dimensional career assessments and personally selected my top matching
    careers from each of the dimensions based on the results.\n";
$content .= "\nBelow are my assessment results and my preferred careers from each dimension:\n\n"
    . "1. From Dominant Multiple Intelligences (MI):\n"
    . $mi_details . " My Preferred Best Fit Careers under my Dominant Multiple Intelligences are:\n"
    . $mi_careers . "\n\n"
    . "2. From Personality Type (MBTI) - " . $personality_type . ":\n"
    . "   My Preferred Best Fit Careers under my personality type are:\n"
    . $personality_careers . "\n\n"
    . "3. From Career Interest (RIASEC):\n - " . implode("\n - ", $user_profile['holland_titles']) . "\n"
    . "   My top 4 preferred Careers under my Career Interests are:\n"
    . $holland_careers . "\n\n"
    . "4. My Top Career Values are:\n"
    . $values_details . "\n\n"
    . $careers_db. "\n\n"
    . "---------------------------------------------------\n\n"
    . "NIGERIAN SENIOR SECONDARY SCHOOL SUBJECT STREAM PLACEMENT STRUCTURE\n\n"
    . "Students take 8–9 subjects (non-technical) or 9–10 subjects (technical): 5–6 core compulsory subjects + one mandatory trade subject + a specialization stream.\n\n"
    . "STREAM OPTIONS (choose the most suitable ONE or rank based on most suitable if recommending more than one match):\n\n"
    . "1. SCIENCE STREAM\n"
    . "   - Core: Biology, Chemistry, Physics\n"
    . "   - Electives (pick 2–3): Agriculture, Further Mathematics, Physical Education, Health Education, Food & Nutrition, Geography, Technical Drawing\n\n"
    . "2. ARTS STREAM (Humanities / Social Science)\n"
    . "   - Core: Government, English Literature, Christian Religious Studies or Islamic Studies, One Nigerian Language (Hausa, Igbo, Yoruba)\n"
    . "   - Electives (pick 2–3): Nigerian History, French, Arabic, Visual Arts, Music, Home Management, Catering Craft\n\n"
    . "3. COMMERCIAL STREAM (Business)\n"
    . "   - Core: Accounting, Commerce, Economics, Marketing\n"
    . "   - Electives (pick 2–3): Geography, Agriculture, Government, French\n\n"
    . "4. TECHNICAL STREAM\n"
    . "   - Core (general, all technical students): English Language, General Mathematics, Digital Technologies, Citizenship and Heritage Studies, Physics, Chemistry\n"
    . "   - Must ALSO pick ONE specialization from the 26 technical fields below, plus 2–3 related electives:\n"
    . "     Specializations: Bricklaying/blocklaying/concreting; Woodwork, carpentry and joinery; Plumbing and pipe fitting; Computer hardware & GSM repair and maintenance; Refrigeration & air-conditioning works; Mechanised agriculture; Autobody works; Catering craft practice; Solar PV installation and maintenance; Fashion design and garment making; Livestock farming/animal husbandry; Fish farming (aquaculture); Motorcycle & tricycle repairs; Painting, decoration and finishes; Welding & fabrication; Auto-electrical wiring; Automobile mechanics; Beauty therapy & cosmetology; Creative media (digital media production); Electronic systems maintenance craft; Furniture making & upholstery; Networking & system security; Social media content creation and management; Tiling & cladding; Automobile CNG conversion and maintenance; Leather works.\n"
    . "   - Technical electives: Technical Drawing (compulsory for engineering/construction options), Further Mathematics (for advanced engineering), or business options (Financial Accounting, Commerce/Marketing, Office Practice, Economics) if on a commercial/technical track.\n"
    . "   - Technical students earn NTC/NBC certification (NABTEB) instead of standard SSCE.\n\n"
    . "COMPULSORY SUBJECTS FOR ALL NON-TECHNICAL STUDENTS (in addition to their subject stream core subjects):\n"
    . "English Language, General Mathematics, Digital Technologies, Citizenship and Heritage Studies, PLUS one mandatory trade subject chosen from:\n"
    . "- Solar PV Installation and Maintenance\n"
    . "- Fashion Design and Garment Making\n"
    . "- Livestock Farming\n"
    . "- Beauty and Cosmetology\n"
    . "- Computer Hardware and GSM Repairs\n"
    . "- Horticulture and Crop Production\n\n"
    . "RULES:\n"
    . "- If recommending Science, Arts, or Commercial Stream, the \"Trade Subject\" MUST be chosen from the mandatory non-technical trade list above (pick ONE best fit).\n"
    . "- If recommending Technical Stream, the \"Trade Subject\" IS the chosen technical specialization from the 26 listed fields (do not pick from the non-technical trade list).\n"
    . "- Do NOT invent subject names, streams, or trades that are not listed above.\n\n"
    . "---------------------------------------------------\n\n"
    . "Act as a professional Academic Advisor and Career Counsellor and generate the structured JSON report described in the system instructions, based on the assessment data above.\n";


$compulsoryCore = ['English Language', 'General Mathematics', 'Digital Technologies', 'Citizenship and Heritage Studies'];

$streamCoreSubjects = [
    'science'    => array_merge($compulsoryCore, ['Biology', 'Chemistry', 'Physics']),
    'arts'       => array_merge($compulsoryCore, ['Government', 'English Literature', 'Christian Religious Studies / Islamic Studies', 'One Nigerian Language (Hausa, Igbo or Yoruba)']),
    'commercial' => array_merge($compulsoryCore, ['Accounting', 'Commerce', 'Economics', 'Marketing']),
    // Technical stream's core already functions as its own compulsory set per the placement structure.
    'technical'  => ['English Language', 'General Mathematics', 'Digital Technologies', 'Citizenship and Heritage Studies', 'Physics', 'Chemistry'],
];


function getCoreSubjectsForStream($streamName, $map)
{
    $key = strtolower($streamName);
    foreach ($map as $needle => $subjects) {
        if (strpos($key, $needle) !== false) {
            return $subjects;
        }
    }
    return [];
}


function getAICareerRecommendations($apiKey, $content)
{
    $url = 'https://api.openai.com/v1/chat/completions';

    $systemPrompt = <<<PROMPT
Act as a professional career counselor and academic advisor analyzing a Nigerian senior secondary student's four-dimensional assessment results (personality type, career interests, dominant intelligences, and career values). Prepare a comprehensive career assessment report for this student, providing Best Fit career recommendations, the best fit subject stream, and trade and elective subjects. Provide justification for your recommendations.

Write the recommendations in clear, professional counselling language, easy for students to understand and apply.

First, CAREFULLY analyze the user's message, which contains:
1. Their assessment results (personality type, career interests, dominant intelligences, and career values)
2. Their selected careers from each dimension
3. The Nigerian senior secondary subject stream placement structure.

Use only the top 3 dominant multiple intelligences except in cases where there's a tie 
or no significant gap in the scores, you can use up to top 5

Respond with ONLY a single valid JSON object. No markdown code fences, no commentary, no text before or after the JSON. The JSON MUST exactly match this schema:

{
  "selected_careers": [
    { "name": string, "why": string, "growth": string }
    // Exactly 3 items. You MUST recommend the three strongest distinct career pathways represented in the student's ALREADY SELECTED careers.
    // Merge duplicates and closely related careers (e.g., Teacher, Lecturer and Professor should be treated as one pathway).
    // Do NOT recommend careers they haven't selected.
    // Analyze which of their chosen careers best match their assessment results across the 4 dimensions.
    // "why" must use "you" language and explain why THEIR specific assessment results fit this career.
  ],
  "ai_recommendations": [
    { "name": string, "why": string, "advantage": string, "growth": string }
    // Exactly 3 items. These are YOUR expert picks based on their ENTIRE profile, combining all four
    // dimensions (intelligences + personality + RIASEC interests + values) and labour market needs, to
    // identify the student's top 3 overall best-fit careers. Do not consider the student list of already selected careers again,  except where one also qualify to be among the most suitable, overall best fit . 
    // Use the blend of the four-dimensional results and labour market needs or opportunities within and outside Nigeria
    // to recommend careers with clear educational pathways and recognized employment opportunities.
    // These should be careers where the unique blend of their top three dominant intelligences,
    // personality type, top three Holland codes (career interests), and top five career values gives
    // them a distinct advantage.
    // rank your career recommendations with percentage indicating how strongly it blends across
    // All four, three, two, or only one dimensions.
    // In "why" justify your recommendations.
    // "advantage" may be an empty string if not applicable. 
  ],
  "future_focused_careers": [
    { "name": string, "why": string }
    // 0-3 items. Include any new-age, future-focused, or globally relevant careers that were not
    // already listed above but strongly align with the student's profile and have clear educational
    // pathways and recognized employment opportunities. Leave this array empty if none apply strongly.
  ],
  "subject_guidance": {
    "streams": [
      {
        "name": string,          // e.g. "Arts Stream"
        "tag": string,           // e.g. "Best Overall Fit" or "Strong Second Option"
        "justification": string, // full paragraph explaining how this stream blends with THEIR personality, interests, intelligences and values
        "electives": [string],   // ONLY the elective subject names for THIS stream, as a clean array (no extra prose in this array)
        "elective_note": string  // short paragraph explaining why these specific electives fit this student
      }
      // 1 or 2 stream objects. Recommend a second stream ONLY if there is a genuinely strong second-best fit.
    ],
    "trade_subject": {
      "name": string,
      "justification": string
    },
    "why_excel": string,
    "growth_potential": string
  },
  "summary": {
    "strengths": string,     // concise summary of the student's core strengths across all 4 dimensions
    "cautions": string,      // potential blind spots or things to watch out for
    "career_fit": string,    // how well their profile fits the recommended direction overall
    "next_steps": string     // concrete, actionable next steps for the student
  }
}

Rules:
- Subject stream names, electives, and trade subjects MUST come only from the Nigerian senior secondary placement structure provided in the user message. Do not invent subjects.
- If recommending Science, Arts, or Commercial Stream, the trade subject MUST come from the mandatory non-technical trade list. If recommending Technical Stream, the trade subject IS the chosen technical specialization.
- Every "electives" array must contain ONLY subject names (short strings), never full sentences.
- Write in clear, warm, professional counselling language, using "you" language throughout, easy for a teenager to understand and apply.
- Output must be valid, parseable JSON — double-check bracket and quote matching before responding.
PROMPT;

    $data = [
        'model' => 'gpt-5.6-luna',
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $content],
        ],
        'response_format' => ['type' => 'json_object'],
        'max_completion_tokens' => 6000,
    ];

    $options = [
        'http' => [
            'header' => "Content-Type: application/json\r\n" .
                "Authorization: Bearer " . $apiKey,
            'method' => 'POST',
            'content' => json_encode($data),
            'timeout' => 120,
            'ignore_errors' => true,
        ],
    ];

    $context = stream_context_create($options);

    try {
        $response = @file_get_contents($url, false, $context);

        if ($response === FALSE) {
            $error = error_get_last();
        error_log('OpenAI career-recommendations connect failure: ' . print_r($error, true));
        throw new Exception("Failed to connect to AI service.");
           
        }

        $responseData = json_decode($response, true);

        if (isset($responseData['error'])) {
            throw new Exception("API Error: " . $responseData['error']['message']);
        }

        if (!isset($responseData['choices'][0]['message']['content'])) {
            throw new Exception("Invalid response format from AI.");
        }

        $raw = trim($responseData['choices'][0]['message']['content']);

        // Safety net: strip ```json fences in case the model adds them despite instructions.
        $raw = preg_replace('/^```(?:json)?\s*/i', '', $raw);
        $raw = preg_replace('/\s*```$/', '', $raw);

        $parsed = json_decode($raw, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($parsed)) {
            throw new Exception("Could not parse the AI response as JSON.");
        }

        return ['ok' => true, 'data' => $parsed];
    } catch (Exception $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

// Get live AI recommendations (structured)
$result = getAICareerRecommendations($apiKey, $content);
$report = $result['ok'] ? $result['data'] : null;
$reportError = $result['ok'] ? null : $result['error'];

/** Small helper so missing keys never trigger PHP notices. */
function rv($arr, $key, $default = '')
{
    return isset($arr[$key]) && $arr[$key] !== '' ? $arr[$key] : $default;
}

$streamColors = ['amber', 'blue', 'emerald', 'purple'];

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Assessment Results - Career Recommendations</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }

        .sidebar {
            transition: all 0.3s ease;
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                position: fixed;
                z-index: 50;
                height: 100vh;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .overlay {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 40;
            }

            .overlay.active {
                display: block;
            }
        }

        .assessment-section {
            margin-bottom: 3rem;
            padding: 2rem;
            background: white;
            border-radius: 1rem;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 1.5rem;
            padding-bottom: 0.75rem;
            border-bottom: 3px solid;
        }

        .mi-title {
            border-color: #10b981;
            color: #10b981;
        }

        .personality-title {
            border-color: #10b981;
            color: #10b981;
        }

        .holland-title {
            border-color: #10B981;
            color: #10B981;
        }

        .values-title {
            border-color: #10b981;
            color: #10b981;
        }

        .career-title {
            border-color: #3B82F6;
            color: #3B82F6;
        }

        .progress-bar {
            height: 10px;
            background-color: #E5E7EB;
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            border-radius: 5px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1rem;
            border-radius: 9999px;
            font-weight: 600;
            font-size: 0.875rem;
            margin: 0.25rem;
        }

        .career-card {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            margin-bottom: 1.5rem;
        }

        .career-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .course-career {
            border-left-color: #8B5CF6;
            background: linear-gradient(to right, #faf5ff, #f3e8ff);
        }

        .ai-career {
            border-left-color: #10B981;
            background: linear-gradient(to right, #f0fdf4, #dcfce7);
        }

        .personality-letter {
            width: 80px;
            height: 80px;
            border-radius: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 2rem;
            color: white;
            margin: 0 auto;
            background: linear-gradient(135deg, #e8479c, #9934e4);
        }

        .holland-code-circle {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.5rem;
            color: white;
            margin: 0 auto;
        }

        .code-R {
            background-color: #EF4444;
        }

        .code-I {
            background-color: #3B82F6;
        }

        .code-A {
            background-color: #8B5CF6;
        }

        .code-S {
            background-color: #10B981;
        }

        .code-E {
            background-color: #F59E0B;
        }

        .code-C {
            background-color: #6B7280;
        }

        .trait-item {
            background-color: #f8fafc;
            border-radius: 0.75rem;
            padding: 1rem;
            margin-bottom: 0.75rem;
            border-left: 4px solid;
            transition: all 0.2s ease;
        }

        .trait-item:hover {
            transform: translateX(4px);
        }

        .value-item {
            background: white;
            border-radius: 0.75rem;
            padding: 1rem;
            margin-bottom: 0.75rem;
            border: 1px solid #E5E7EB;
            position: relative;
            padding-left: 3rem;
        }

        .value-rank {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            width: 2rem;
            height: 2rem;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: white;
        }

        .page-anchor {
            position: relative;
            top: -80px;
            visibility: hidden;
        }

        .ai-loading {
            text-align: center;
            padding: 3rem;
        }

        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3B82F6;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        .error-message {
            background-color: #fee2e2;
            border: 1px solid #ef4444;
            color: #dc2626;
            padding: 1.5rem;
            border-radius: 0.75rem;
            margin-bottom: 1.5rem;
        }

        .intelligence-card {
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .intelligence-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }

        .intelligence-rank {
            position: absolute;
            top: 0;
            right: 0;
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #8B5CF6, #6366F1);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.25rem;
            border-bottom-left-radius: 1rem;
        }

        .strength-tag {
            display: inline-block;
            background-color: #f3f4f6;
            color: #4b5563;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            margin: 0.125rem;
        }

        .career-tag {
            display: inline-block;
            background-color: #e0e7ff;
            color: #4f46e5;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            margin: 0.125rem;
        }

        @media (max-width: 768px) {
            .intelligence-item {
                padding: 15px !important;
                margin-bottom: 15px !important;
            }
        }

        .score-bar {
            height: 10px;
            background-color: #E5E7EB;
            border-radius: 5px;
            overflow: hidden;
            margin: 10px 0;
        }

        .score-fill {
            height: 100%;
            border-radius: 5px;
            background-color: #8B5CF6;
        }

        .percentage-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            background-color: #8B5CF6;
            color: white;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
            margin-left: 10px;
        }

        .star-rating {
            display: inline-flex;
            align-items: center;
            margin-top: 10px;
        }

        .star {
            color: #FBBF24;
            margin-right: 2px;
        }

        .color-box {
            display: inline-block;
            width: 16px;
            height: 16px;
            border-radius: 4px;
            margin-right: 8px;
        }

        .personality-letter {
            animation: float 3s ease-in-out infinite;
        }

        .personality-letter:nth-child(1) {
            animation-delay: 0s;
        }

        .personality-letter:nth-child(2) {
            animation-delay: 0.2s;
        }

        .personality-letter:nth-child(3) {
            animation-delay: 0.4s;
        }

        .personality-letter:nth-child(4) {
            animation-delay: 0.6s;
        }

        @keyframes float {

            0%,
            100% {
                transform: translateY(0px);
            }

            50% {
                transform: translateY(-10px);
            }
        }

        .analysis-section {
            border-left: 4px solid #6366f1;
            padding: 1.5rem 1.5rem 1.5rem 2rem;
            margin-bottom: 2rem;
            background: white;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }

        .description-item,
        .strength-item,
        .weakness-item,
        .field-item,
        .trait-item {
            background-color: #f8fafc;
            border-radius: 0.75rem;
            padding: 1rem 1.25rem;
            margin-bottom: 0.75rem;
            border-left-width: 4px;
            transition: all 0.2s ease;
        }

        .description-item:hover,
        .strength-item:hover,
        .weakness-item:hover,
        .field-item:hover,
        .trait-item:hover {
            transform: translateX(4px);
        }

        .description-item {
            border-left-color: #8b5cf6;
            background: linear-gradient(135deg, #faf5ff, #f3e8ff);
        }

        .strength-item {
            border-left-color: #10b981;
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
        }

        .weakness-item {
            border-left-color: #ef4444;
            background: linear-gradient(135deg, #fef2f2, #fee2e2);
        }

        .field-item {
            border-left-color: #3b82f6;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
        }

        .trait-item {
            border-left-color: #f59e0b;
            background: linear-gradient(135deg, #fffbeb, #fef3c7);
        }

        .general-strength-item {
            border-left-color: #059669;
            background: linear-gradient(135deg, #ecfdf5, #d1fae5);
            border-radius: 0.75rem;
            padding: 1rem 1.25rem;
            margin-bottom: 0.75rem;
            border-left-width: 4px;
        }

        .general-weakness-item {
            border-left-color: #dc2626;
            background: linear-gradient(135deg, #fef2f2, #fecaca);
            border-radius: 0.75rem;
            padding: 1rem 1.25rem;
            margin-bottom: 0.75rem;
            border-left-width: 4px;
        }

        .letter-description {
            font-size: 0.6rem;
            opacity: 0.8;
            margin-top: 4px;
            font-weight: 500;
        }

        .letter-explanation {
            font-size: 0.75rem;
            opacity: 0.7;
            margin-top: 2px;
        }

        .letter-percentage {
            font-size: 1.2rem;
            font-weight: bold;
            margin-top: 10px;
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .flex.justify-center.items-start.space-x-6.mb-8 {
            flex-wrap: nowrap;
        }

        .trait-percentage {
            font-size: 0.9rem;
            font-weight: 600;
            color: #7c3aed;
            margin-top: 4px;
        }

        @media (max-width: 768px) {
            .flex.justify-center.items-start.space-x-6.mb-8 {
                flex-direction: column;
                align-items: center;
                gap: 2rem;
                margin-bottom: 2rem;
            }

            .personality-letter {
                width: 80px !important;
                height: 80px !important;
                font-size: 2.5rem !important;
            }

            .flex.flex-col.items-center {
                text-align: center;
                width: 100%;
            }

            .letter-explanation {
                max-width: 200px !important;
                font-size: 0.8rem !important;
                padding: 0 10px;
                margin: 0 auto;
            }

            .mt-8 h3 {
                font-size: 1.5rem !important;
                text-align: center;
                padding: 0 10px;
            }

            .mt-8 p {
                padding: 0 15px;
                text-align: center;
            }

            .traits-grid {
                grid-template-columns: 1fr !important;
            }
        }

        .holland-code {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 24px;
            color: white;
            margin-right: 15px;
        }

        .pdf-mode .no-pdf {
            display: none !important;
        }

        .pdf-mode #pdf-report {
            display: block !important;
            width: 1200px !important;
            margin: 0 auto;
            background: #fff;
        }

        .logo-h {
            font-family: 'Montserrat', sans-serif !important;
            font-size: 40px !important;
        }

        .logo-p {
            font-family: 'Montserrat', sans-serif !important;
            font-size: 9.2px !important;
        }

        @media (min-width: 200px) and (max-width: 640px) {
            .logo-h {
                font-size: 25px !important;
            }

            .logo-p {
                font-size: 6.1px !important;
            }
        }

        .pdf-mode .logo-h {
            margin-bottom: 10px;
        }

        .pdf-mode #top-yellow {
            width: 25% !important;
        }

        .pdf-mode #top-green {
            width: 55% !important;
        }

        /* Subject stream card styles */
        .subject-stream-card {
            transition: all 0.3s ease;
        }

        .subject-stream-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.1);
        }

        .stream-badge {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .stream-badge-primary {
            background-color: #dbeafe;
            color: #1d4ed8;
        }

        .stream-badge-secondary {
            background-color: #fef3c7;
            color: #b45309;
        }

        .subject-tag {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
            background-color: #f1f5f9;
            color: #334155;
            margin: 2px 4px 2px 0;
        }

        .subject-tag:hover {
            background-color: #e2e8f0;
        }

        .trade-tag {
            display: inline-block;
            padding: 6px 16px;
            border-radius: 9999px;
            font-size: 0.85rem;
            font-weight: 600;
            background-color: #d1fae5;
            color: #065f46;
        }

        .detail-box {
            background-color: #f8fafc;
            border-radius: 0.75rem;
            padding: 1rem 1.25rem;
            border-left: 4px solid #6366f1;
            margin-bottom: 0.75rem;
        }

        .detail-box-green {
            border-left-color: #10b981;
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
        }

        .detail-box-purple {
            border-left-color: #8b5cf6;
            background: linear-gradient(135deg, #faf5ff, #f3e8ff);
        }

        .detail-box-amber {
            border-left-color: #f59e0b;
            background: linear-gradient(135deg, #fffbeb, #fef3c7);
        }

        .detail-box-blue {
            border-left-color: #3b82f6;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
        }
    </style>
</head>

<body class="bg-gray-50">
    <!-- Mobile Menu Button -->
    <div class="lg:hidden fixed top-4 left-4 z-50">
        <button id="menuToggle" class="bg-white p-2 rounded-lg shadow-md text-gray-700">
            <i class="fas fa-bars"></i>
        </button>
    </div>

    <!-- Overlay for mobile menu -->
    <div id="overlay" class="overlay"></div>

    <div class="flex">
        <!-- Sidebar -->
        <div class="sidebar fixed top-0 left-0 h-screen w-64 bg-[#111b36] text-white">
            <div class="flex flex-col h-full">
                <div class="p-6 border-b border-[#45aa49]">
                    <h1 class="text-xl font-bold flex items-center text-[#f5b100]">
                        <img src="logo.jpeg" alt="Logo" class="h-8 w-8 mr-2 rounded-full" />
                        <span class="text-[#f5b100]">Career</span><span class="text-[#45aa49]">Pointa</span>
                    </h1>
                </div>

                <nav class="p-4 flex-1 overflow-y-auto custom-scrollbar">
                    <ul class="space-y-2">
                        <?php foreach ($menus as $menu):
                            $menu_parts = explode('/', trim($menu['href'], '/'));
                            $menu_category = $menu_parts[0];

                            $allowed_pages = $access[$package_type] ?? [];
                            $allowed = false;

                            foreach ($allowed_pages as $allowed_item) {
                                if (str_starts_with($allowed_item, $menu_category)) {
                                    $allowed = true;
                                    break;
                                }
                            }

                            if ($menu['href'] === 'home') {
                                $allowed = true;
                            }
                        ?>
                            <li>
                                <a href="<?php echo $allowed ? $menu['href'] : '#'; ?>" class="flex items-center p-3 rounded-lg transition-colors 
                        <?php echo $allowed ? 'hover:bg-[#45aa49]' : 'opacity-50 cursor-not-allowed'; ?>">
                                    <i class="<?php echo $menu['icon']; ?> mr-3"></i>
                                    <?php echo $menu['label']; ?>
                                    <?php if (!$allowed): ?>
                                        <i class="fas fa-lock pl-2"></i>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </nav>

                <div class="mt-auto w-full p-4 border-t border-[#45aa49]">
                    <div class="flex items-center">
                        <div class="w-10 h-10 rounded-full bg-[#f5b100] flex items-center justify-center">
                            <span class="font-bold"><?php echo $initials ?></span>
                        </div>
                        <div class="ml-3">
                            <p class="font-medium"><?php echo htmlspecialchars($full_name) ?></p>
                            <p class="text-xs text-purple-200">Student</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="flex-1 ml-0 lg:ml-64 overflow-auto">
            <!-- Header -->
            <header class="bg-white shadow-sm p-4 pt-16 lg:pt-4 relative z-40">
                <div class="flex justify-between items-center">
                    <div class="flex items-center space-x-4">
                        <div class="relative font-bold text-2xl text-center md:text-left">
                            <span class="text-[#f5b100]">Career</span><span class="text-[#45aa49]">Pointa</span>
                        </div>
                    </div>
                </div>
            </header>

            <?php if (in_array(false, $progress_check, true)): ?>
                <section class="flex items-center justify-center min-h-screen bg-slate-50 p-6">
                    <div class="relative w-full max-w-2xl overflow-hidden rounded-3xl bg-white border border-slate-200 shadow-xl shadow-slate-200/50">
                        <div class="absolute -top-24 -right-24 h-48 w-48 bg-indigo-50 rounded-full blur-3xl"></div>
                        <div class="absolute -bottom-24 -left-24 h-48 w-48 bg-blue-50 rounded-full blur-3xl"></div>

                        <div class="relative p-8 md:p-12">
                            <div class="flex items-center gap-4 mb-6">
                                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-lg shadow-indigo-200">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18c-2.305 0-4.408.867-6 2.292m0-14.25v14.25" />
                                    </svg>
                                </div>
                            </div>

                            <div class="space-y-4">
                                <p class="text-lg leading-relaxed text-slate-600">
                                    You have to complete all assessments before your final report becomes available.
                                </p>
                                <p class="text-slate-500">
                                    To provide an accurate analysis of your skills, we require the full completion of all assigned assessments. Your comprehensive performance report will unlock automatically once these steps are finished.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

            <?php else: ?>
                <!-- Main Content -->
                <main id="pdf-report" class="p-6 relative">
                    <div class="max-w-7xl mx-auto">
                        <!-- Top decorative section -->
                        <div class="flex justify-between items-start" style="position: absolute; top:-5px; width:100%">
                            <svg id="top-yellow" viewBox="0 0 300 30" width="25%" height="30">
                                <polygon points="0,0 300,0 240,30 0,30" fill="#F2B01E" />
                            </svg>

                            <svg id="top-green" viewBox="0 0 660 50" width="55%" height="50">
                                <polygon points="0,0 660,0 660,50 80,50" fill="#4CAF50" />
                            </svg>
                        </div>

                        <div class="relative z-10 px-16 pt-20">
                            <!-- Logo Row -->
                            <div class="flex items-center gap-2 sm:gap-4">
                                <img src="logo.png" class="w-20 h-20 sm:w-32 sm:h-32">
                                <div>
                                    <h1 class="text-xl sm:text-3xl font-bold tracking-tight logo-h">
                                        <span class="text-[#4CAF50]">Career</span><span class="text-[#F2B01E]">Pointa</span>
                                    </h1>
                                    <p class="text-[0.6rem] sm:text-xs tracking-[0.2em] sm:tracking-[0.25em] text-gray-500 mt-1 logo-p">
                                        CAREER ASSESSMENT & GUIDANCE HUB
                                    </p>
                                </div>
                            </div>

                            <!-- Title -->
                            <div class="mt-6 sm:mt-10">
                                <h2 class="text-base sm:text-xl font-extrabold text-[#2d365f] tracking-wide">
                                    COMPREHENSIVE CAREER ASSESSMENT REPORT
                                </h2>
                                <div class="h-[2px] bg-[#4CAF50] mt-2 w-full"></div>
                            </div>

                            <!-- Information -->
                            <div class="mt-6 space-y-3 text-[16px] text-gray-800">
                                <p>
                                    <span class="font-extrabold text-[#2E7D32]">Name:</span>
                                    <span class="font-extrabold"><?php echo $user->full_name ?></span>
                                </p>
                                <p>
                                    <span class="font-extrabold">School:</span>
                                    <?php echo $user->school ?>
                                </p>
                                <p>
                                    <span class="font-extrabold">Parents Phone No:</span>
                                    <?php echo $user->phone ?>
                                </p>
                                <p>
                                    <span class="font-extrabold">Email:</span>
                                    <?php echo $user->email ?>
                                </p>
                                <p>
                                    <span class="font-extrabold">Class:</span> Class
                                    <?php echo $user->current_class ?>
                                </p>
                                <p><span class="font-extrabold">State:</span><?php echo $user->state ?></p>
                            </div>
                        </div>

                        <!-- Quick Navigation -->
                        <div class="mb-8 p-4 bg-white rounded-xl shadow-sm">
                            <div class="flex flex-wrap justify-center gap-4">
                                <a href="#multiple-intelligence" class="px-4 py-2 bg-purple-100 text-purple-700 rounded-lg font-medium hover:bg-purple-200 transition">
                                    <i class="fas fa-brain mr-2"></i>Multiple Intelligence
                                </a>
                                <a href="#personality-type" class="px-4 py-2 bg-pink-100 text-pink-700 rounded-lg font-medium hover:bg-pink-200 transition">
                                    <i class="fas fa-user mr-2"></i>Personality Type
                                </a>
                                <a href="#career-interest" class="px-4 py-2 bg-green-100 text-green-700 rounded-lg font-medium hover:bg-green-200 transition">
                                    <i class="fas fa-graduation-cap mr-2"></i>Career Interest
                                </a>
                                <a href="#career-values" class="px-4 py-2 bg-yellow-100 text-yellow-700 rounded-lg font-medium hover:bg-yellow-200 transition">
                                    <i class="fas fa-star mr-2"></i>Career Values
                                </a>
                                <a href="#career-recommendations" class="px-4 py-2 bg-blue-100 text-blue-700 rounded-lg font-medium hover:bg-blue-200 transition">
                                    <i class="fas fa-briefcase mr-2"></i>Career Recommendations
                                </a>
                            </div>
                        </div>

                        <!-- ====================
                        1. MULTIPLE INTELLIGENCE SECTION
                        ==================== -->
                        <div id="multiple-intelligence" class="page-anchor"></div>
                        <div class="assessment-section">
                            <div class="section-title mi-title">
                                <i class="fas fa-brain mr-2"></i>Multiple Intelligence Results
                            </div>

                            <?php if (!empty($activity_one)): ?>
                                <?php
                                $titles = [];
                                $averages = [];
                                $percentages = [];
                                $colors = [];

                                $colorPalette = ['#EF4444', '#3B82F6', '#10B981', '#F59E0B', '#8B5CF6'];

                                $counter = 0;
                                $totalAverage = 0;
                                $totalPercentage = 0;

                                foreach ($activity_one as $row):
                                    if ($counter >= 5) break;

                                    $titles[] = $row->title;
                                    $averages[] = floatval($row->average);
                                    $percentages[] = ($row->average / 4) * 100;
                                    $colors[] = $colorPalette[$counter];

                                    $totalAverage += $row->average;
                                    $totalPercentage += ($row->average / 4) * 100;

                                    $counter++;
                                endforeach;
                                ?>

                                <div class="mb-10 p-6 bg-white rounded-xl border border-gray-200 shadow-sm">
                                    <h2 class="text-2xl font-bold mb-4 text-purple-700">Top 5 Dominant Intelligences Breakdown</h2>

                                    <div class="bg-gradient-to-r from-purple-50 to-pink-50 p-6 rounded-xl border border-purple-200">
                                        <h3 class="text-xl font-bold text-purple-800 mb-4">Performance Summary</h3>

                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                            <div>
                                                <h4 class="font-bold text-gray-700 mb-3">Individual Scores:</h4>
                                                <div class="space-y-3">
                                                    <?php for ($i = 0; $i < count($titles); $i++): ?>
                                                        <div class="flex justify-between items-center p-2 bg-white rounded border">
                                                            <div class="flex items-center">
                                                                <span class="color-box" style="background-color: <?php echo $colors[$i]; ?>"></span>
                                                                <span class="font-medium" style="text-transform: uppercase;"><?php echo $titles[$i]; ?></span>
                                                            </div>
                                                            <div class="text-right">
                                                                <span class="font-bold" style="color: <?php echo $colors[$i]; ?>">
                                                                    <?php echo number_format($averages[$i], 2); ?>/4
                                                                </span>
                                                                <span class="text-sm text-gray-500 ml-2">
                                                                    (<?php echo number_format($percentages[$i], 1); ?>%)
                                                                </span>
                                                            </div>
                                                        </div>
                                                    <?php endfor; ?>
                                                </div>
                                            </div>

                                            <div>
                                                <h4 class="font-bold text-gray-700 mb-3">Overall Totals:</h4>
                                                <div class="space-y-4">
                                                    <div class="p-4 bg-white rounded-lg border">
                                                        <div class="flex justify-between items-center mb-2">
                                                            <span class="font-bold text-gray-700">Total Average Score:</span>
                                                            <span class="text-2xl font-bold text-green-600">
                                                                <?php echo number_format($totalAverage, 2); ?>/20
                                                            </span>
                                                        </div>
                                                        <div class="text-sm text-gray-500">Sum of all 5 intelligence scores</div>
                                                    </div>

                                                    <div class="p-4 bg-white rounded-lg border">
                                                        <div class="flex justify-between items-center mb-2">
                                                            <span class="font-bold text-gray-700">Average Percentage:</span>
                                                            <span class="text-2xl font-bold text-green-600">
                                                                <?php echo number_format($totalPercentage / max(1, count($percentages)), 1); ?>%
                                                            </span>
                                                        </div>
                                                        <div class="text-sm text-gray-500">Average of all 5 intelligence percentages</div>
                                                    </div>

                                                    <div class="p-4 bg-white rounded-lg border">
                                                        <div class="flex justify-between items-center mb-2">
                                                            <span class="font-bold text-gray-700">Highest Score:</span>
                                                            <span class="text-xl font-bold" style="color: <?php echo $colors[0]; ?>">
                                                                <?php echo number_format(max($averages), 2); ?>/4
                                                            </span>
                                                        </div>
                                                        <div class="text-sm text-gray-500">
                                                            <?php echo $titles[array_search(max($averages), $averages)]; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <h2 class="text-2xl font-bold mb-6 text-purple-700">Your Top 5 Dominant Multiple Intelligences:</h2>

                                <?php
                                $counter = 0;
                                foreach ($activity_one as $row):
                                    if ($counter >= 5) break;
                                    $counter++;

                                    $percentage = ($row->average / 4) * 100;
                                    $percentage_formatted = number_format($percentage, 1);

                                    $explanation = getAIExplanation($row->title, $apiKey);
                                ?>
                                    <div class="intelligence-item mb-8 p-6 border border-gray-200 rounded-lg bg-gray-50 hover:bg-white transition-colors duration-300">
                                        <div class="flex justify-between items-start mb-4">
                                            <div>
                                                <p style="text-transform: uppercase;" class="text-xl font-bold text-purple-700">
                                                    <?php echo htmlspecialchars($row->title); ?> INTELLIGENCE
                                                </p>
                                                <p class="text-gray-600">Rank #<?php echo $counter; ?></p>
                                            </div>
                                            <div class="text-right">
                                                <span class="font-bold text-green-600 text-lg"><?php echo number_format($row->average, 2); ?>/4</span>
                                                <span class="percentage-badge"><?php echo $percentage_formatted; ?>%</span>
                                            </div>
                                        </div>

                                        <div class="mb-4">
                                            <div class="flex justify-between items-center mb-2">
                                                <span class="font-medium text-gray-700">Score Progress:</span>
                                                <span class="text-sm text-gray-500">
                                                    <?php echo $percentage_formatted; ?>% of maximum score
                                                </span>
                                            </div>

                                            <div class="score-bar">
                                                <div class="score-fill" style="width: <?php echo $percentage; ?>%;"></div>
                                            </div>

                                            <div class="flex justify-between text-xs text-gray-500 mt-1">
                                                <span>0%</span>
                                                <span>25%</span>
                                                <span>50%</span>
                                                <span>75%</span>
                                                <span>100%</span>
                                            </div>

                                            <div class="star-rating">
                                                <span class="text-gray-700 font-medium mr-2">Rating:</span>
                                                <?php
                                                $score = $row->average;
                                                $stars = ($score / 4) * 5;
                                                $fullStars = floor($stars);
                                                $halfStar = ($stars - $fullStars) >= 0.5;
                                                $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);

                                                for ($i = 0; $i < $fullStars; $i++): ?>
                                                    <i class="fas fa-star star"></i>
                                                <?php endfor; ?>

                                                <?php if ($halfStar): ?>
                                                    <i class="fas fa-star-half-alt star"></i>
                                                <?php endif; ?>

                                                <?php for ($i = 0; $i < $emptyStars; $i++): ?>
                                                    <i class="far fa-star star"></i>
                                                <?php endfor; ?>

                                                <span class="ml-2 text-gray-600">(<?php echo number_format($stars, 1); ?>/5)</span>
                                            </div>
                                        </div>

                                        <div class="mt-4 p-4 bg-blue-50 rounded-lg border border-blue-100">
                                            <p class="font-medium text-gray-800 mb-2">What this means for you:</p>
                                            <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($explanation)); ?></p>
                                        </div>
                                    </div>

                                    <?php if ($counter < 5 && $counter < count($activity_one)): ?>
                                        <hr class="my-6 border-gray-300">
                                    <?php endif; ?>
                                <?php endforeach; ?>

                            <?php else: ?>
                                <div class="text-center py-8">
                                    <i class="fas fa-chart-bar text-gray-300 text-5xl mb-4"></i>
                                    <p class="text-gray-600 mb-4">No Multiple Intelligence report found. Please complete the assessment.</p>
                                    <a href="page-one" class="inline-block bg-purple-600 text-white px-6 py-2 rounded-lg hover:bg-purple-700 transition-colors">
                                        Take Assessment
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- ====================
                        2. PERSONALITY TYPE SECTION
                        ==================== -->
                        <div id="personality-type" class="page-anchor"></div>
                        <div class="assessment-section">
                            <div class="section-title personality-title">
                                <i class="fas fa-user mr-2"></i>Personality Type Results
                            </div>

                            <!-- start personality -->
                            <!-- Animated Personality Type with Descriptions -->
                            <div class="flex justify-center items-start space-x-6 mb-8">
                                <?php
                                // Define letter meanings and percentages for each position

                                // Get each letter
                                $letters = str_split($personality_type);
                                $dichotomies = [
                                    '1' => 'E VS I',
                                    '2' => 'S VS N',
                                    '3' => 'T VS F',
                                    '4' => 'J VS P'
                                ];

                                for ($i = 0; $i < 4; $i++):
                                    $letter = $letters[$i];
                                    $position = $i + 1;
                                    $data = $letter_data[$position][$letter];
                                    $dichotomy = $dichotomies[$position];

                                ?>
                                    <div class="flex flex-col items-center">
                                        <div
                                            class="personality-letter bg-gradient-to-br from-[#e8479c] to-[#9934e4] text-white text-5xl font-bold w-24 h-24 rounded-2xl flex items-center justify-center shadow-lg transform hover:scale-110 transition-transform duration-300 mb-2 relative">
                                            <?php echo $letter; ?>

                                        </div>
                                        <div class="text-center">
                                            <div class="letter-description text-green-600 font-bold">
                                                <?php echo $data[0]; ?>
                                            </div>
                                            <div class="letter-explanation text-gray-600 max-w-[120px]">
                                                <?php echo $data[1]; ?>
                                            </div>

                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <!-- end personality -->

                            <!-- Personality Type Header -->
                            <div class="mb-8 text-center">
                                <!-- <div class="personality-letter mb-4">
                                <?php echo $personality_type; ?>
                            </div> -->
                                <h3 class="text-2xl font-bold text-gray-800 mb-2">
                                    <?php echo $personality_type; ?>
                                    <?php if (isset($type_nicknames[$personality_type])): ?>
                                        <span class=text-green-600"> -
                                            "<?php echo $type_nicknames[$personality_type][0]; ?>"</span>
                                    <?php endif; ?>
                                </h3>
                                <?php if (isset($type_nicknames[$personality_type])): ?>
                                    <p class="text-gray-600 capitalize"><?php echo $type_nicknames[$personality_type][1]; ?></p>
                                <?php endif; ?>
                            </div>

                            <!-- start trait -->
                            <!-- Detailed Trait Descriptions -->
                            <div class="mt-6 mb-4">
                                <h3 class="text-lg font-bold text-gray-800 mb-4 flex items-center">
                                    <i class="fas fa-list-check text-amber-500 mr-2"></i>
                                    Your Trait Analysis
                                </h3>
                                <div class="space-y-3">
                                    <?php foreach ($traits as $trait): ?>
                                        <div class="flex items-start">
                                            <i class="fas fa-check-circle text-green-500 mt-1 mr-3"></i>
                                            <p class="text-gray-700"><?php echo $trait; ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <!-- end trait -->

                            <!-- About This Personality -->
                            <div class="mb-8 p-6 bg-gradient-to-r from-pink-50 to-purple-50 rounded-xl">
                                <h4 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                                    <i class="fas fa-info-circle mr-2 text-pink-600"></i>
                                    About Your Personality Type
                                </h4>
                                <p class="text-gray-700"><?php echo $personality_info['about']; ?></p>
                            </div>

                            <!-- start personality -->
                            <?php
                            if ($analysis_result): ?>
                                <div class="mb-8">
                                    <div class="bg-gradient-to-r from-purple-600 to-pink-600 p-6 text-white rounded-t-2xl">
                                        <h2 class="text-2xl font-bold">Your Personality Analysis</h2>
                                        <p class="text-purple-200 mt-2">Insights tailored specifically to your assessment
                                            results</p>
                                    </div>

                                    <div class="bg-white p-8 space-y-8 rounded-b-2xl shadow-lg">
                                        <?php
                                        // Clean up the response first
                                        $clean_result = str_replace('**', '', $analysis_result);

                                        // Try to split by common section markers
                                        $sections = preg_split('/(?:^|\n)(?=\S)/', $clean_result);

                                        // Group sections by content type
                                        $section_groups = [];
                                        $current_group = '';

                                        foreach ($sections as $section) {
                                            $section = trim($section);
                                            if (empty($section))
                                                continue;

                                            // Check for section headers
                                            $lower_section = strtolower($section);

                                            if (
                                                strpos($lower_section, 'personality description') !== false ||
                                                strpos($lower_section, 'overview') !== false ||
                                                (strlen($section) < 100 && (strpos($lower_section, 'personality') !== false ||
                                                    strpos($lower_section, 'about') !== false))
                                            ) {
                                                $current_group = 'personality';
                                            } elseif (strpos($lower_section, 'general strength') !== false) {
                                                $current_group = 'general_strengths';
                                            } elseif (strpos($lower_section, 'general weakness') !== false) {
                                                $current_group = 'general_weaknesses';
                                            } elseif (strpos($lower_section, 'key strength') !== false && strpos($lower_section, 'career') !== false) {
                                                $current_group = 'career_strengths';
                                            } elseif (
                                                strpos($lower_section, 'potential weakness') !== false ||
                                                (strpos($lower_section, 'weakness') !== false && strpos($lower_section, 'professional') !== false)
                                            ) {
                                                $current_group = 'career_weaknesses';
                                            } elseif (
                                                strpos($lower_section, 'career description') !== false ||
                                                strpos($lower_section, 'suitable field') !== false ||
                                                strpos($lower_section, 'job field') !== false
                                            ) {
                                                $current_group = 'careers';
                                            } elseif (
                                                strpos($lower_section, 'recommended subject') !== false ||
                                                strpos($lower_section, 'educational') !== false ||
                                                strpos($lower_section, 'education') !== false
                                            ) {
                                                $current_group = 'education';
                                            }

                                            if ($current_group) {
                                                if (!isset($section_groups[$current_group])) {
                                                    $section_groups[$current_group] = '';
                                                }
                                                $section_groups[$current_group] .= $section . "\n\n";
                                            }
                                        }

                                        // Display sections in order
                                        $display_order = [
                                            'personality' => ['fas fa-user', 'text-purple-500', 'About Your Personality', 'description-item'],
                                            'general_strengths' => ['fas fa-star', 'text-green-600', 'Your General Strengths', 'general-strength-item'],
                                            'general_weaknesses' => ['fas fa-exclamation-circle', 'text-red-600', 'Your General Weaknesses', 'general-weakness-item'],
                                            'career_strengths' => ['fas fa-check-circle', 'text-green-500', 'Your Key Strengths for Career Success', 'strength-item'],
                                            'career_weaknesses' => ['fas fa-exclamation-triangle', 'text-red-500', 'Your Potential Professional Weaknesses', 'weakness-item'],
                                            'careers' => ['fas fa-briefcase', 'text-blue-500', 'Careers That Fit You', 'field-item'],
                                            'education' => ['fas fa-graduation-cap', 'text-indigo-500', 'What You Could Study', 'field-item']
                                        ];

                                        foreach ($display_order as $key => $display_info) {
                                            if (isset($section_groups[$key]) && !empty(trim($section_groups[$key]))) {
                                                $content = trim($section_groups[$key]);

                                                // Remove the section title if it's included in content
                                                $content_lines = explode("\n", $content);
                                                $first_line = trim($content_lines[0]);

                                                // Check if first line looks like a title
                                                if (
                                                    strlen($first_line) < 100 && (
                                                        stripos($first_line, 'personality') !== false ||
                                                        stripos($first_line, 'strength') !== false ||
                                                        stripos($first_line, 'weakness') !== false ||
                                                        stripos($first_line, 'career') !== false ||
                                                        stripos($first_line, 'education') !== false
                                                    )
                                                ) {
                                                    array_shift($content_lines);
                                                    $content = implode("\n", $content_lines);
                                                }

                                                if (!empty(trim($content))) {
                                                    echo '<div class="analysis-section">';
                                                    echo '<h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">';
                                                    echo '<i class="' . $display_info[0] . ' ' . $display_info[1] . ' mr-3"></i>';
                                                    echo $display_info[2];
                                                    echo '</h2>';

                                                    // Format the content
                                                    $lines = explode("\n", $content);
                                                    $has_bullets = false;

                                                    foreach ($lines as $line) {
                                                        $line = trim($line);
                                                        if (empty($line))
                                                            continue;

                                                        // Check for bullet points or numbered lists
                                                        if (
                                                            preg_match('/^[-•*]\s+(.+)$/', $line, $matches) ||
                                                            preg_match('/^\d+\.\s+(.+)$/', $line, $matches)
                                                        ) {
                                                            $has_bullets = true;
                                                            echo '<div class="' . $display_info[3] . ' content-item">' . $matches[1] . '</div>';
                                                        } elseif (strpos($line, ':') !== false) {
                                                            $has_bullets = true;
                                                            $parts = explode(':', $line, 2);
                                                            $item = '<strong>' . trim($parts[0]) . ':</strong> ' . trim($parts[1]);
                                                            echo '<div class="' . $display_info[3] . ' content-item">' . $item . '</div>';
                                                        } else {
                                                            // If line doesn't start with bullet but previous lines did, it might be continuation
                                                            if ($has_bullets) {
                                                                echo '<div class="' . $display_info[3] . ' content-item">' . $line . '</div>';
                                                            } else {
                                                                echo '<p class="text-gray-700 mb-3">' . $line . '</p>';
                                                            }
                                                        }
                                                    }

                                                    echo '</div>';
                                                }
                                            }
                                        }

                                        // If no sections were detected, display everything as one section
                                        if (empty($section_groups)) {
                                            echo '<div class="analysis-section">';
                                            echo '<h2 class="text-xl font-bold text-gray-800 mb-6 flex items-center">';
                                            echo '<i class="fas fa-user text-purple-500 mr-3"></i>';
                                            echo 'Your Personality Analysis';
                                            echo '</h2>';
                                            echo '<div class="text-gray-700 whitespace-pre-line">' . nl2br($clean_result) . '</div>';
                                            echo '</div>';
                                        }
                                        ?>
                                    </div>
                                </div>


                            <?php endif ?>
                            <!-- end personality -->

                            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
                                <!-- Strengths -->
                                <div class="bg-white p-6 rounded-xl border border-green-200">
                                    <h4 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                                        <i class="fas fa-check-circle mr-2 text-green-600"></i>
                                        Your Strengths
                                    </h4>
                                    <ul class="space-y-3">
                                        <?php foreach ($personality_info['strengths'] as $strength): ?>
                                            <li class="flex items-start">
                                                <i class="fas fa-check text-green-500 mt-1 mr-3"></i>
                                                <span class="text-gray-700"><?php echo htmlspecialchars($strength); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                                <!-- Weaknesses -->
                                <div class="bg-white p-6 rounded-xl border border-red-200">
                                    <h4 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                                        <i class="fas fa-exclamation-triangle mr-2 text-red-600"></i>
                                        Areas for Growth
                                    </h4>
                                    <ul class="space-y-3">
                                        <?php foreach ($personality_info['weaknesses'] as $weakness): ?>
                                            <li class="flex items-start">
                                                <i class="fas fa-times text-red-500 mt-1 mr-3"></i>
                                                <span class="text-gray-700"><?php echo htmlspecialchars($weakness); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>

                                <!-- Key Traits -->
                                <div class="bg-white p-6 rounded-xl border border-blue-200">
                                    <h4 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                                        <i class="fas fa-star mr-2 text-blue-600"></i>
                                        Key Personality Traits
                                    </h4>
                                    <ul class="space-y-3">
                                        <?php foreach ($personality_info['traits'] as $trait): ?>
                                            <li class="flex items-start">
                                                <i class="fas fa-arrow-right text-blue-500 mt-1 mr-3"></i>
                                                <span class="text-gray-700"><?php echo htmlspecialchars($trait); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>



                            <!-- Personality Dimensions -->
                            <div class="mb-8">
                                <h4 class="text-xl font-bold text-gray-800 mb-6">Your Personality Type Result:</h4>
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                    <?php
                                    $letters = str_split($personality_type);
                                    $dichotomies = ['E/I', 'S/N', 'T/F', 'J/P'];
                                    for ($i = 0; $i < 4; $i++):
                                        $letter = $letters[$i];
                                        $data = $letter_data[$i + 1][$letter];
                                        $other_letter = ($letter == 'E') ? 'I' : (($letter == 'I') ? 'E' : (($letter == 'S') ? 'N' : (($letter == 'N') ? 'S' : (($letter == 'T') ? 'F' : (($letter == 'F') ? 'T' : (($letter == 'J') ? 'P' : 'J'))))));
                                        $your_percentage = $data[2];
                                        $other_percentage = $data[3];
                                    ?>
                                        <div class="bg-white p-4 rounded-xl border border-gray-200 text-center">
                                            <div
                                                class="w-16 h-16 rounded-full bg-[#45aa49] flex items-center justify-center text-white text-2xl font-bold mx-auto mb-3">
                                                <?php echo $letter; ?>
                                            </div>
                                            <div class="font-bold text-gray-800 text-lg mb-1"><?php echo $data[0]; ?></div>
                                            <div class="text-sm text-gray-500 mb-3"><?php echo $dichotomies[$i]; ?></div>

                                            <div class="relative pt-1">
                                                <div class="flex mb-2 items-center justify-between">
                                                    <div>
                                                        <span class="text-xs font-semibold inline-block text-[#45aa49]">
                                                            <?php echo number_format($your_percentage, 1); ?>%
                                                        </span>
                                                    </div>
                                                    <div>
                                                        <span class="text-xs font-semibold inline-block text-gray-400">
                                                            <?php echo number_format($other_percentage, 1); ?>%
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="progress-bar">
                                                    <div class="progress-fill"
                                                        style="width: <?php echo $your_percentage; ?>%; background: #45aa49">
                                                    </div>
                                                </div>
                                                <div class="flex justify-between text-xs text-gray-500 mt-1">
                                                    <span><?php echo $letter; ?></span>
                                                    <span><?php echo $other_letter; ?></span>
                                                </div>
                                            </div>

                                            <div class="text-xs text-gray-600 mt-3">
                                                <?php echo $data[1]; ?>
                                            </div>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>

                            <!-- Work Environment Preferences -->
                            <div class="p-6 bg-gradient-to-r from-purple-50 to-pink-50 rounded-xl">
                                <h4 class="text-xl font-bold text-gray-800 mb-4">Where You'll Thrive:</h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <h5 class="font-bold text-gray-700 mb-2">Ideal Work Environment:</h5>
                                        <ul class="space-y-2">
                                            <?php
                                            $work_env = [];
                                            if ($a_or_b_one == 'A') {
                                                $work_env[] = 'Dynamic, social settings with lots of interaction';
                                            } else {
                                                $work_env[] = 'Quiet, focused environments with minimal interruptions';
                                            }
                                            if ($a_or_b_two == 'A') {
                                                $work_env[] = 'Clear, practical tasks with tangible results';
                                            } else {
                                                $work_env[] = 'Creative, future-oriented projects with big-picture thinking';
                                            }
                                            if ($a_or_b_three == 'A') {
                                                $work_env[] = 'Logical, objective decision-making processes';
                                            } else {
                                                $work_env[] = 'Values-based, harmonious team dynamics';
                                            }
                                            if ($a_or_b_four == 'A') {
                                                $work_env[] = 'Structured, organized workplaces with clear deadlines';
                                            } else {
                                                $work_env[] = 'Flexible, adaptive settings with room for spontaneity';
                                            }

                                            foreach ($work_env as $item):
                                            ?>
                                                <li class="flex items-start">
                                                    <i class="fas fa-check text-green-500 mt-1 mr-3"></i>
                                                    <span class="text-gray-700"><?php echo $item; ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>

                                    <div>
                                        <h5 class="font-bold text-gray-700 mb-2">Leadership Style:</h5>
                                        <p class="text-gray-700 mb-4">
                                            <?php
                                            if ($personality_type[0] == 'E') {
                                                echo 'You lead by energizing and motivating teams, preferring collaborative decision-making.';
                                            } else {
                                                echo 'You lead by example and deep analysis, preferring to work independently before presenting solutions.';
                                            }
                                            ?>
                                        </p>

                                        <h5 class="font-bold text-gray-700 mb-2">Stress Management:</h5>
                                        <p class="text-gray-700">
                                            You manage stress best by <?php
                                                                        if ($personality_type[3] == 'J') {
                                                                            echo 'creating structure, setting clear priorities, and following established plans.';
                                                                        } else {
                                                                            echo 'keeping options open, adapting to changing circumstances, and exploring multiple solutions.';
                                                                        }
                                                                        ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ====================
                        3. CAREER INTEREST SECTION
                        ==================== -->
                        <div id="career-interest" class="page-anchor"></div>
                        <div class="assessment-section">
                            <div class="section-title holland-title">
                                <i class="fas fa-graduation-cap mr-2"></i>Career Interest (Holland Codes) Results
                            </div>

                            <div class="mb-6 p-4 bg-gradient-to-r from-green-50 to-emerald-50 rounded-xl">
                                <h3 class="font-bold text-gray-800 mb-2">Your Holland Code Combination:
                                    <span class="text-green-700">
                                        <?php
                                        $codes = [];
                                        foreach ($holland_display_data as $h) {
                                            $codes[] = $h['code'];
                                        }
                                        echo implode('', $codes);
                                        ?>
                                    </span>
                                </h3>
                                <p class="text-gray-600">This combination represents your work personality and preferred environments.</p>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                                <?php foreach ($holland_display_data as $holland): ?>
                                    <div class="bg-white p-6 rounded-xl border border-gray-200 text-center">
                                        <div class="holland-code-circle code-<?php echo $holland['code']; ?> mb-4">
                                            <?php echo $holland['code']; ?>
                                        </div>
                                        <h4 class="font-bold text-gray-800 text-xl mb-2"><?php echo $holland['name']; ?></h4>

                                        <div class="text-2xl font-bold text-green-600 mb-2">
                                            <?php echo $holland['average']; ?>/5
                                        </div>
                                        <div class="progress-bar mb-2">
                                            <div class="progress-fill" style="width: <?php echo $holland['percentage']; ?>%; background-color: #10B981;">
                                            </div>
                                        </div>
                                        <div class="text-sm font-medium text-gray-700">
                                            <?php echo $holland['percentage']; ?>%
                                        </div>
                                        <div class="mt-3">
                                            <span class="badge bg-green-100 text-green-800">Rank #<?php echo $holland['rank']; ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <h2 class="text-2xl font-bold mb-6 text-purple-700">Your Top 3 Holland Codes:</h2>

                            <?php
                            $counter = 0;
                            foreach ($holland_codes as $row):
                                $counter++;
                                $code_info = getHollandCodeInfo($row->title ?? '');
                                $explanation = getHollandCodeExplanation($code_info['name'], $row->average ?? 0, $apiKey);
                                $careers = getCareerSuggestions($row->title ?? '');

                                $percentage = (($row->average ?? 0) / 5) * 100;
                                $percentage_formatted = number_format($percentage, 1);
                            ?>
                                <div class="holland-item mb-8 p-6 border border-gray-200 rounded-lg bg-gray-50 hover:bg-white transition-colors duration-300">
                                    <div class="flex items-center mb-4">
                                        <div class="holland-code code-<?php echo $code_info['code'] ?>">
                                            <?php echo $code_info['code'] ?>
                                        </div>
                                        <div class="flex-1">
                                            <div class="flex justify-between items-start">
                                                <div>
                                                    <h3 class="text-xl font-bold text-gray-800"><?php echo $code_info['name'] ?></h3>
                                                    <p class="text-gray-600"><?php echo $code_info['description'] ?></p>
                                                </div>
                                                <div class="text-right">
                                                    <span class="font-bold text-green-600 text-lg">Rank #<?php echo $counter ?></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <div class="flex justify-between items-center mb-2">
                                            <div>
                                                <span class="font-medium text-gray-700">Score: </span>
                                                <span class="font-bold text-green-600"><?php echo number_format($row->average ?? 0, 2) ?>/5.00</span>
                                                <span class="percentage-badge ml-2"><?php echo $percentage_formatted ?>%</span>
                                            </div>
                                            <div class="text-sm text-gray-500">
                                                Percentage: <span class="font-bold"><?php echo $percentage_formatted ?>%</span>
                                            </div>
                                        </div>

                                        <div class="score-bar">
                                            <div class="score-fill" style="width: <?php echo $percentage ?>%; background-color: #8B5CF6;"></div>
                                        </div>

                                        <div class="flex justify-between text-xs text-gray-500 mt-1">
                                            <span>0%</span>
                                            <span>25%</span>
                                            <span>50%</span>
                                            <span>75%</span>
                                            <span>100%</span>
                                        </div>

                                        <div class="star-rating mt-3">
                                            <span class="text-gray-700 font-medium mr-2">Rating:</span>
                                            <?php
                                            $average_val = $row->average ?? 0;
                                            $fullStars = floor($average_val);
                                            $halfStar = ($average_val - $fullStars) >= 0.5;
                                            $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);

                                            for ($i = 0; $i < $fullStars; $i++): ?>
                                                <i class="fas fa-star star"></i>
                                            <?php endfor; ?>

                                            <?php if ($halfStar): ?>
                                                <i class="fas fa-star-half-alt star"></i>
                                            <?php endif; ?>

                                            <?php for ($i = 0; $i < $emptyStars; $i++): ?>
                                                <i class="far fa-star star"></i>
                                            <?php endfor; ?>

                                            <span class="ml-2 text-gray-600">(<?php echo number_format($average_val, 1) ?>/5)</span>
                                        </div>
                                    </div>

                                    <div class="mt-4 p-4 bg-blue-50 rounded-lg border border-blue-100">
                                        <p class="font-medium text-gray-800 mb-2">What this means for you:</p>
                                        <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($explanation)); ?></p>
                                    </div>

                                    <div class="mt-4 p-3 bg-yellow-50 rounded-lg border border-yellow-100">
                                        <p class="font-medium text-gray-800 mb-1">Career Suggestions:</p>
                                        <p class="text-sm text-gray-600">
                                            <?php echo htmlspecialchars($careers); ?>
                                        </p>
                                    </div>
                                </div>

                                <?php if ($counter < count($holland_codes)): ?>
                                    <hr class="my-6 border-gray-300">
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <!-- ====================
                        4. CAREER VALUES SECTION
                        ==================== -->
                        <div id="career-values" class="page-anchor"></div>
                        <div class="assessment-section">
                            <div class="section-title values-title">
                                <i class="fas fa-star mr-2"></i>Career Values Results
                            </div>

                            <div class="mb-6 p-4 bg-gradient-to-r from-yellow-50 to-amber-50 rounded-xl">
                                <h3 class="font-bold text-gray-800 mb-2">Your Top 5 Career Values</h3>
                                <p class="text-gray-600">These values indicate what's most important to you in a work environment and career.</p>
                            </div>

                            <div class="p-6">
                                <?php if (!empty($rows_cv)): ?>
                                    <?php
                                    $titles = [];
                                    $averages = [];
                                    $percentages = [];

                                    $counter = 0;
                                    foreach ($rows_cv as $row):
                                        if ($counter >= 5) break;

                                        $titles[] = $row->title;
                                        $averages[] = floatval($row->average);
                                        $percentages[] = ($row->average / 4) * 100;

                                        $counter++;
                                    endforeach;
                                    ?>

                                    <div class="mt-8 overflow-x-auto">
                                        <table class="w-full border-collapse">
                                            <thead>
                                                <tr class="bg-gradient-to-r from-gray-50 to-blue-50">
                                                    <th class="text-left py-3 px-4 font-semibold text-gray-700 border">Rank</th>
                                                    <th class="text-left py-3 px-4 font-semibold text-gray-700 border">Career Value</th>
                                                    <th class="text-left py-3 px-4 font-semibold text-gray-700 border">Score</th>
                                                    <th class="text-left py-3 px-4 font-semibold text-gray-700 border">Percentage</th>
                                                    <th class="text-left py-3 px-4 font-semibold text-gray-700 border">Progress</th>
                                                    <th class="text-left py-3 px-4 font-semibold text-gray-700 border">Level</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php for ($i = 0; $i < count($titles); $i++):
                                                    $percentage_val = floatval($percentages[$i]);
                                                    $formatted_title = ucwords(str_replace('_', ' ', $titles[$i]));

                                                    if ($percentage_val >= 85) {
                                                        $importance = "Very High";
                                                        $importance_class = "bg-gradient-to-r from-green-100 to-emerald-100 text-green-800";
                                                    } elseif ($percentage_val >= 70) {
                                                        $importance = "High";
                                                        $importance_class = "bg-gradient-to-r from-blue-100 to-cyan-100 text-blue-800";
                                                    } elseif ($percentage_val >= 50) {
                                                        $importance = "Moderate";
                                                        $importance_class = "bg-gradient-to-r from-yellow-100 to-amber-100 text-yellow-800";
                                                    } else {
                                                        $importance = "Low";
                                                        $importance_class = "bg-gradient-to-r from-gray-100 to-slate-100 text-gray-800";
                                                    }
                                                ?>
                                                    <tr class="border-b border-gray-200 hover:bg-gray-50 transition-colors">
                                                        <td class="py-3 px-4 border">
                                                            <div class="flex items-center">
                                                                <div class="w-10 h-10 flex items-center justify-center rounded-full text-white font-bold shadow-sm"
                                                                    style="background: linear-gradient(135deg, <?php echo $colors[$i]; ?>, <?php echo adjustColorBrightness($colors[$i], -20); ?>)">
                                                                    <?php echo $i + 1 ?>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td class="py-3 px-4 border">
                                                            <div class="font-semibold text-gray-800"><?php echo $formatted_title; ?></div>
                                                            <div class="text-sm text-gray-500">Career Value</div>
                                                        </td>
                                                        <td class="py-3 px-4 border">
                                                            <div class="font-bold text-gray-800 text-lg">
                                                                <?php echo number_format($averages[$i], 2); ?>/4
                                                            </div>
                                                            <div class="text-sm text-gray-500">Raw score</div>
                                                        </td>
                                                        <td class="py-3 px-4 border">
                                                            <div class="flex items-center">
                                                                <div class="text-2xl font-bold text-green-600 mr-3">
                                                                    <?php echo number_format($percentage_val, 1); ?>%
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td class="py-3 px-4 border">
                                                            <div class="flex items-center">
                                                                <div class="w-32 bg-gray-200 rounded-full h-2.5 mr-3">
                                                                    <div class="h-2.5 rounded-full"
                                                                        style="width: <?php echo $percentage_val; ?>%; background: linear-gradient(90deg, <?php echo $colors[$i]; ?>, <?php echo adjustColorBrightness($colors[$i], 30); ?>)">
                                                                    </div>
                                                                </div>
                                                                <span class="text-sm font-medium text-gray-700"><?php echo number_format($percentage_val, 0); ?>%</span>
                                                            </div>
                                                        </td>
                                                        <td class="py-3 px-4 border">
                                                            <span class="inline-block px-3 py-2 rounded-lg text-sm font-semibold <?php echo $importance_class; ?>">
                                                                <?php echo $importance; ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                <?php endfor; ?>

                                                <tr class="bg-gradient-to-r from-gray-50 to-blue-50">
                                                    <td class="py-4 px-4 border" colspan="2">
                                                        <div class="font-bold text-gray-800">Overall Assessment</div>
                                                        <div class="text-sm text-gray-500">Based on 5 values</div>
                                                    </td>
                                                    <td class="py-4 px-4 border">
                                                        <div class="text-xl font-bold text-green-600">
                                                            <?php echo number_format(array_sum($averages), 2); ?>/20
                                                        </div>
                                                    </td>
                                                    <td class="py-4 px-4 border">
                                                        <div class="text-xl font-bold text-green-600">
                                                            <?php echo number_format(array_sum($percentages) / max(1, count($percentages)), 1); ?>%
                                                        </div>
                                                    </td>
                                                    <td class="py-4 px-4 border" colspan="2">
                                                        <div class="flex items-center">
                                                            <div class="w-40 bg-gray-200 rounded-full h-3 mr-3">
                                                                <div class="h-3 rounded-full bg-gradient-to-r from-green-400 to-blue-500"
                                                                    style="width: <?php echo array_sum($percentages) / max(1, count($percentages)); ?>%">
                                                                </div>
                                                            </div>
                                                            <span class="text-sm font-medium text-gray-700">
                                                                <?php echo number_format(array_sum($percentages) / max(1, count($percentages)), 0); ?>%
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <hr class="my-8 border-gray-300">

                                    <h2 class="text-2xl font-bold mb-6 text-purple-700">Your Top 5 Career Values Analysis:</h2>

                                    <?php
                                    $counter = 0;
                                    foreach ($rows_cv as $row):
                                        if ($counter >= 5) break;
                                        $counter++;

                                        $percentage = ($row->average / 4) * 100;
                                        $percentage_formatted = number_format($percentage, 1);

                                        $explanation = getAIExplanations($row->title, $apiKey);
                                    ?>
                                        <div class="intelligence-item mb-8 p-6 border border-gray-200 rounded-lg bg-gray-50 hover:bg-white transition-colors duration-300">
                                            <div class="flex justify-between items-start mb-4">
                                                <div>
                                                    <p style="text-transform: uppercase;" class="text-xl font-bold text-purple-700">
                                                        <?php echo htmlspecialchars($row->title); ?>
                                                    </p>
                                                    <p class="text-gray-600">Rank #<?php echo $counter; ?></p>
                                                </div>
                                                <div class="text-right">
                                                    <span class="font-bold text-green-600 text-lg"><?php echo number_format($row->average, 2); ?>/4</span>
                                                    <span class="percentage-badge"><?php echo $percentage_formatted; ?>%</span>
                                                </div>
                                            </div>

                                            <div class="mb-4">
                                                <div class="flex justify-between items-center mb-2">
                                                    <span class="font-medium text-gray-700">Score Progress:</span>
                                                    <span class="text-sm text-gray-500">
                                                        <?php echo $percentage_formatted; ?>% of maximum score
                                                    </span>
                                                </div>

                                                <div class="score-bar">
                                                    <div class="score-fill" style="width: <?php echo $percentage; ?>%;"></div>
                                                </div>

                                                <div class="flex justify-between text-xs text-gray-500 mt-1">
                                                    <span>0%</span>
                                                    <span>25%</span>
                                                    <span>50%</span>
                                                    <span>75%</span>
                                                    <span>100%</span>
                                                </div>

                                                <div class="star-rating">
                                                    <span class="text-gray-700 font-medium mr-2">Rating:</span>
                                                    <?php
                                                    $score = $row->average;
                                                    $stars = ($score / 4) * 5;
                                                    $fullStars = floor($stars);
                                                    $halfStar = ($stars - $fullStars) >= 0.5;
                                                    $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);

                                                    for ($i = 0; $i < $fullStars; $i++): ?>
                                                        <i class="fas fa-star star"></i>
                                                    <?php endfor; ?>

                                                    <?php if ($halfStar): ?>
                                                        <i class="fas fa-star-half-alt star"></i>
                                                    <?php endif; ?>

                                                    <?php for ($i = 0; $i < $emptyStars; $i++): ?>
                                                        <i class="far fa-star star"></i>
                                                    <?php endfor; ?>

                                                    <span class="ml-2 text-gray-600">(<?php echo number_format($stars, 1); ?>/5)</span>
                                                </div>
                                            </div>

                                            <?php if ($explanation !== null): ?>
                                                <div class="mt-4 p-4 bg-blue-50 rounded-lg border border-blue-100">
                                                    <p class="font-medium text-gray-800 mb-2">What this value means for your career:</p>
                                                    <p class="text-gray-700"><?php echo nl2br(htmlspecialchars($explanation)); ?></p>
                                                </div>
                                            <?php else: ?>
                                                <div class="mt-4 p-4 bg-yellow-50 rounded-lg border border-yellow-100">
                                                    <p class="font-medium text-yellow-800 mb-2">
                                                        <i class="fas fa-exclamation-triangle mr-2"></i>
                                                        Live Explanation Unavailable
                                                    </p>
                                                    <p class="text-yellow-700">The AI explanation for this career value is currently unavailable. Please try again later.</p>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($counter < 5 && $counter < count($rows_cv)): ?>
                                            <hr class="my-6 border-gray-300">
                                        <?php endif; ?>
                                    <?php endforeach; ?>

                                <?php else: ?>
                                    <div class="text-center py-8">
                                        <i class="fas fa-star text-gray-300 text-5xl mb-4"></i>
                                        <p class="text-gray-600 mb-4">No Career Values results found. Please complete the assessment.</p>
                                        <a href="../activity-four/page-one" class="inline-block bg-purple-600 text-white px-6 py-2 rounded-lg hover:bg-purple-700 transition-colors">
                                            Take Career Values Assessment
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- ====================
                        5. SELECTED COURSES
                        ==================== -->
                        <?php if (!empty($course_names)): ?>
                            <div class="assessment-section mb-8">
                                <div class="section-title" style="border-color: #6366f1; color: #6366f1;">
                                    <i class="fas fa-book mr-2"></i>Your Selected Careers
                                </div>

                                <div class="p-6 bg-gradient-to-r from-indigo-50 to-blue-50 rounded-xl">
                                    <div class="flex flex-wrap gap-3">
                                        <?php foreach ($course_names as $index => $course): ?>
                                            <?php list($label, $rest) = array_pad(explode(':', $course, 2), 2, ''); ?>
                                            <div class="px-6 py-3 bg-white border border-indigo-200 rounded-lg shadow-sm">

                                                <span class="font-semibold text-gray-800"><?php echo htmlspecialchars(trim($label)); ?>:</span>
                                                <span class="font-normal text-gray-800 ml-1"><?php echo htmlspecialchars(trim($rest)); ?></span>

                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <p class="mt-4 text-gray-600 text-sm">
                                        These courses provide the foundation for your career recommendations below.
                                    </p>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- ====================
                        6. CAREER RECOMMENDATIONS SECTION - REDESIGNED
                        ==================== -->
                        <div id="career-recommendations" class="page-anchor"></div>
                        <div class="mx-auto px-4 py-10 space-y-8">



                            <?php if (!$report): ?>
                                <!-- Clean, professional error state — no raw/unstructured content is ever displayed -->
                                <div class="bg-white rounded-2xl shadow-xl border border-red-100 p-8 text-center">
                                    <div class="w-14 h-14 rounded-full bg-red-100 text-red-600 flex items-center justify-center mx-auto mb-4">
                                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </div>
                                    <h2 class="text-xl font-bold text-gray-800 mb-2">We couldn't generate your report</h2>
                                    <p class="text-gray-500 text-sm mb-1">Please try refreshing the page. If the problem continues, contact support.</p>
                                    <?php if ($reportError): ?>
                                        <p class="text-xs text-gray-400 mt-4">Reference: <?php echo htmlspecialchars($reportError); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>

                                <!-- Section: Careers From Your Selections -->
                                <?php if (!empty($report['selected_careers'])): ?>
                                    <div class="bg-white rounded-2xl shadow-xl overflow-hidden border border-blue-100">
                                        <div class="bg-gradient-to-r from-blue-600 to-indigo-600 p-6">
                                            <h3 class="text-2xl font-bold text-white flex items-center">
                                                <svg class="w-8 h-8 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                </svg>
                                                Top Careers From Your Selections
                                            </h3>
                                            <p class="text-blue-100 mt-2 text-sm">Best-fit careers drawn directly from the career paths you chose</p>
                                        </div>
                                        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
                                            <?php foreach ($report['selected_careers'] as $i => $c): ?>
                                                <div class="bg-blue-50 border border-blue-200 rounded-xl p-5 flex flex-col">
                                                    <div class="w-8 h-8 rounded-full bg-blue-600 text-white flex items-center justify-center text-sm font-bold mb-3"><?php echo $i + 1; ?></div>
                                                    <h4 class="font-bold text-gray-800 mb-2"><?php echo htmlspecialchars(rv($c, 'name')); ?></h4>
                                                    <p class="text-sm text-gray-600 mb-3"><span class="font-semibold text-blue-700">Why you'll excel:</span> <?php echo htmlspecialchars(rv($c, 'why')); ?></p>
                                                    <p class="text-sm text-gray-600 mt-auto"><span class="font-semibold text-blue-700">Growth potential:</span> <?php echo htmlspecialchars(rv($c, 'growth')); ?></p>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Section: AI Career Recommendations -->
                                <?php if (!empty($report['ai_recommendations'])): ?>
                                    <div class="bg-white rounded-2xl shadow-xl overflow-hidden border border-purple-100">
                                        <div class="bg-gradient-to-r from-purple-600 to-violet-600 p-6">
                                            <h3 class="text-2xl font-bold text-white flex items-center">
                                                <svg class="w-8 h-8 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                </svg>
                                                AI-Recommended Careers
                                            </h3>
                                            <p class="text-purple-100 mt-2 text-sm">Careers matched to your complete profile, beyond your own selections</p>
                                        </div>
                                        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
                                            <?php foreach ($report['ai_recommendations'] as $i => $c): ?>
                                                <div class="bg-purple-50 border border-purple-200 rounded-xl p-5 flex flex-col">
                                                    <div class="w-8 h-8 rounded-full bg-purple-600 text-white flex items-center justify-center text-sm font-bold mb-3"><?php echo $i + 4; ?></div>
                                                    <h4 class="font-bold text-gray-800 mb-2"><?php echo htmlspecialchars(rv($c, 'name')); ?></h4>
                                                    <p class="text-sm text-gray-600 mb-2"><span class="font-semibold text-purple-700">Why you'll excel:</span> <?php echo htmlspecialchars(rv($c, 'why')); ?></p>
                                                    <?php if (rv($c, 'advantage')): ?>
                                                        <p class="text-sm text-gray-600 mb-2"><span class="font-semibold text-purple-700">Your advantage:</span> <?php echo htmlspecialchars(rv($c, 'advantage')); ?></p>
                                                    <?php endif; ?>
                                                    <p class="text-sm text-gray-600 mt-auto"><span class="font-semibold text-purple-700">Growth potential:</span> <?php echo htmlspecialchars(rv($c, 'growth')); ?></p>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Section: Future-Focused & Globally Relevant Careers -->
                                <?php if (!empty($report['future_focused_careers'])): ?>
                                    <div class="bg-white rounded-2xl shadow-xl overflow-hidden border border-teal-100">
                                        <div class="bg-gradient-to-r from-teal-600 to-cyan-600 p-6">
                                            <h3 class="text-2xl font-bold text-white flex items-center">
                                                <svg class="w-8 h-8 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                                </svg>
                                                Future-Focused & Globally Relevant Careers
                                            </h3>
                                            <p class="text-teal-100 mt-2 text-sm">Emerging and globally relevant paths that strongly align with your profile</p>
                                        </div>
                                        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
                                            <?php foreach ($report['future_focused_careers'] as $c): ?>
                                                <div class="bg-teal-50 border border-teal-200 rounded-xl p-5 flex flex-col">
                                                    <h4 class="font-bold text-gray-800 mb-2"><?php echo htmlspecialchars(rv($c, 'name')); ?></h4>
                                                    <p class="text-sm text-gray-600"><?php echo htmlspecialchars(rv($c, 'why')); ?></p>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Section: Subject Stream & Optional Subjects (grouped per stream) -->
                                <?php if (!empty($report['subject_guidance'])):
                                    $sg = $report['subject_guidance'];
                                    $streams = rv($sg, 'streams', []);
                                    $trade = rv($sg, 'trade_subject', []);
                                ?>
                                    <div class="bg-white rounded-2xl shadow-xl overflow-hidden border border-amber-100">
                                        <div class="bg-gradient-to-r from-amber-600 to-orange-600 p-6">
                                            <h3 class="text-2xl font-bold text-white flex items-center">
                                                <svg class="w-8 h-8 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                                </svg>
                                                Subject Stream & Optional Subjects
                                            </h3>
                                            <p class="text-amber-100 mt-2 text-sm">Your recommended academic path, aligned with your career goals and assessment results</p>
                                        </div>

                                        <div class="p-6 space-y-6">

                                            <?php if (!empty($streams)): ?>
                                                <div>
                                                    <h4 class="text-lg font-bold text-gray-800 mb-4 flex items-center border-b border-amber-200 pb-3">
                                                        <svg class="w-5 h-5 mr-2 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                                        </svg>
                                                        Recommended Subject Stream<?php echo count($streams) > 1 ? 's' : ''; ?>
                                                    </h4>

                                                    <!-- Each stream card is fully self-contained: name, justification, and ONLY that stream's electives -->
                                                    <div class="grid grid-cols-1 <?php echo count($streams) > 1 ? 'lg:grid-cols-2' : ''; ?> gap-5">
                                                        <?php foreach ($streams as $index => $stream):
                                                            $color = $streamColors[$index % count($streamColors)];
                                                            $electives = rv($stream, 'electives', []);
                                                            $coreSubjects = getCoreSubjectsForStream(rv($stream, 'name'), $streamCoreSubjects);
                                                        ?>
                                                            <div class="bg-gradient-to-br from-<?php echo $color; ?>-50 to-white border-2 border-<?php echo $color; ?>-200 rounded-xl p-5">
                                                                <div class="flex items-start justify-between mb-3">
                                                                    <h5 class="font-bold text-gray-800 text-lg"><?php echo htmlspecialchars(rv($stream, 'name')); ?></h5>
                                                                    <?php if (rv($stream, 'tag')): ?>
                                                                        <span class="text-xs bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-700 px-2.5 py-1 rounded-full font-semibold whitespace-nowrap ml-2">
                                                                            <?php echo htmlspecialchars(rv($stream, 'tag')); ?>
                                                                        </span>
                                                                    <?php endif; ?>
                                                                </div>

                                                                <?php if (rv($stream, 'justification')): ?>
                                                                    <p class="text-gray-600 text-sm leading-relaxed mb-4"><?php echo htmlspecialchars(rv($stream, 'justification')); ?></p>
                                                                <?php endif; ?>

                                                                <?php if (!empty($coreSubjects)): ?>
                                                                    <div class="mb-4 pb-4 border-b border-<?php echo $color; ?>-200/70">
                                                                        <p class="text-xs font-semibold text-<?php echo $color; ?>-700 uppercase tracking-wide mb-2.5">
                                                                            Core Subjects <span class="text-gray-400 normal-case font-normal">(compulsory)</span>
                                                                        </p>
                                                                        <ul class="grid grid-cols-1 sm:grid-cols-2 gap-y-1.5 gap-x-3">
                                                                            <?php foreach ($coreSubjects as $core): ?>
                                                                                <li class="flex items-start text-sm text-gray-700">
                                                                                    <svg class="w-4 h-4 mt-0.5 mr-1.5 text-<?php echo $color; ?>-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                                                    </svg>
                                                                                    <?php echo htmlspecialchars($core); ?>
                                                                                </li>
                                                                            <?php endforeach; ?>
                                                                        </ul>
                                                                    </div>
                                                                <?php endif; ?>

                                                                <?php if (!empty($electives)): ?>
                                                                    <p class="text-xs font-semibold text-<?php echo $color; ?>-700 uppercase tracking-wide mb-2">
                                                                        Elective Subjects <span class="text-gray-400 normal-case font-normal">(choose 2–3)</span>
                                                                    </p>
                                                                    <div class="flex flex-wrap gap-2 mb-3">
                                                                        <?php foreach ($electives as $elective): ?>
                                                                            <span class="text-xs bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-700 px-2.5 py-1 rounded-full font-medium">
                                                                                <?php echo htmlspecialchars($elective); ?>
                                                                            </span>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                    <?php if (rv($stream, 'elective_note')): ?>
                                                                        <p class="text-gray-500 text-xs leading-relaxed"><?php echo htmlspecialchars(rv($stream, 'elective_note')); ?></p>
                                                                    <?php endif; ?>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (rv($trade, 'name')): ?>
                                                <div>
                                                    <h4 class="text-lg font-bold text-gray-800 mb-3 flex items-center border-b border-emerald-200 pb-3">
                                                        <svg class="w-5 h-5 mr-2 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                                                        </svg>
                                                        Trade / Vocational Subject
                                                    </h4>
                                                    <div class="bg-gradient-to-r from-emerald-50 to-teal-50 border-2 border-emerald-200 rounded-xl p-4">
                                                        <div class="flex items-start">
                                                            <div class="w-12 h-12 rounded-full bg-emerald-500 text-white flex items-center justify-center text-xl font-bold shadow-md mr-4 flex-shrink-0">T</div>
                                                            <div>
                                                                <span class="text-emerald-800 font-semibold text-lg"><?php echo htmlspecialchars(rv($trade, 'name')); ?></span>
                                                                <p class="text-emerald-700 text-sm mt-1 leading-relaxed"><?php echo htmlspecialchars(rv($trade, 'justification')); ?></p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (rv($sg, 'why_excel')): ?>
                                                <div>
                                                    <h4 class="text-lg font-bold text-gray-800 mb-3 flex items-center border-b border-green-200 pb-3">
                                                        <svg class="w-5 h-5 mr-2 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                        </svg>
                                                        Why You'll Excel in This Path
                                                    </h4>
                                                    <div class="bg-gradient-to-r from-green-50 to-emerald-50 border-l-4 border-green-500 rounded-lg p-4">
                                                        <p class="text-gray-700 leading-relaxed"><?php echo htmlspecialchars(rv($sg, 'why_excel')); ?></p>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (rv($sg, 'growth_potential')): ?>
                                                <div>
                                                    <h4 class="text-lg font-bold text-gray-800 mb-3 flex items-center border-b border-purple-200 pb-3">
                                                        <svg class="w-5 h-5 mr-2 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                                        </svg>
                                                        Growth & Future Opportunities
                                                    </h4>
                                                    <div class="bg-gradient-to-r from-purple-50 to-indigo-50 border-l-4 border-purple-500 rounded-lg p-4">
                                                        <p class="text-gray-700 leading-relaxed"><?php echo htmlspecialchars(rv($sg, 'growth_potential')); ?></p>
                                                    </div>
                                                </div>
                                            <?php endif; ?>

                                        </div>
                                    </div>
                                <?php endif; ?>

                                <!-- Section 8: Career Report Summary -->
                                <?php if (!empty($report['summary'])):
                                    $sum = $report['summary'];
                                ?>
                                    <div class="bg-white rounded-2xl shadow-xl overflow-hidden border border-slate-200">
                                        <div class="bg-gradient-to-r from-slate-700 to-slate-800 p-6">
                                            <h3 class="text-2xl font-bold text-white flex items-center">
                                                <svg class="w-8 h-8 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                </svg>
                                                Career Report Summary
                                            </h3>
                                            <p class="text-slate-300 mt-2 text-sm">A concise, professional closing summary of your assessment</p>
                                        </div>

                                        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-5">
                                            <?php if (rv($sum, 'strengths')): ?>
                                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-5">
                                                    <div class="flex items-center mb-3">
                                                        <div class="w-9 h-9 rounded-lg bg-teal-500 text-white flex items-center justify-center mr-3">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                            </svg>
                                                        </div>
                                                        <h4 class="font-bold text-gray-800">Core Strengths</h4>
                                                    </div>
                                                    <p class="text-gray-600 text-sm leading-relaxed"><?php echo htmlspecialchars(rv($sum, 'strengths')); ?></p>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (rv($sum, 'cautions')): ?>
                                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-5">
                                                    <div class="flex items-center mb-3">
                                                        <div class="w-9 h-9 rounded-lg bg-amber-500 text-white flex items-center justify-center mr-3">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-8.18 14.14A1 1 0 003 19.5h18a1 1 0 00.89-1.5L13.71 3.86a1 1 0 00-1.72 0z" />
                                                            </svg>
                                                        </div>
                                                        <h4 class="font-bold text-gray-800">Points to Watch</h4>
                                                    </div>
                                                    <p class="text-gray-600 text-sm leading-relaxed"><?php echo htmlspecialchars(rv($sum, 'cautions')); ?></p>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (rv($sum, 'career_fit')): ?>
                                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-5">
                                                    <div class="flex items-center mb-3">
                                                        <div class="w-9 h-9 rounded-lg bg-indigo-500 text-white flex items-center justify-center mr-3">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                            </svg>
                                                        </div>
                                                        <h4 class="font-bold text-gray-800">Overall Career Fit</h4>
                                                    </div>
                                                    <p class="text-gray-600 text-sm leading-relaxed"><?php echo htmlspecialchars(rv($sum, 'career_fit')); ?></p>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (rv($sum, 'next_steps')): ?>
                                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-5">
                                                    <div class="flex items-center mb-3">
                                                        <div class="w-9 h-9 rounded-lg bg-rose-500 text-white flex items-center justify-center mr-3">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                                            </svg>
                                                        </div>
                                                        <h4 class="font-bold text-gray-800">Strategic Next Steps</h4>
                                                    </div>
                                                    <p class="text-gray-600 text-sm leading-relaxed"><?php echo htmlspecialchars(rv($sum, 'next_steps')); ?></p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                            <?php endif; ?>

                        </div>

                        <div class="no-pdf flex flex-wrap gap-2 items-center justify-start p-4 bg-gray-50 mt-4">
                            <button id="downloadPdf" class="inline-flex items-center px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-md transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                </svg>
                                Download PDF
                            </button>

                            <button id="shareBtn" class="inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-md transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2">
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"></path>
                                </svg>
                                Share
                            </button>

                            <button onclick="window.print()" class="inline-flex items-center px-4 py-2 bg-purple-600 hover:bg-purple-700 text-white text-sm font-medium rounded-md transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2">
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path>
                                </svg>
                                Print
                            </button>
                        </div>

                        <div class="text-gray-600 mb-4">
                            <p class="italic font-extrabold mb-2 text-[#2d365f]">Disclaimer</p>
                            <p class="italic text-sm leading-relaxed">
                                This report is intended for educational and career guidance purposes only and
                                should not be used as a sole determinant for academic placement or career decisions.
                            </p>
                        </div>

                        <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4 text-xs md:text-sm pb-5">
                            <div class="flex gap-3 md:gap-4 items-center w-full md:w-auto">
                                <img src="start_young.jpeg" class="h-16 md:h-24 w-auto">
                                <div>
                                    <p class="font-extrabold text-[#2d365f]">Powered By:</p>
                                    <p>Start Young Career Academy,</p>
                                    <p>A Subsidiary Of SITEC, Nigeria</p>
                                    <p class="text-[#2E7D32]">+234 813 783 3748</p>
                                    <p>Support@careerpointa.app</p>
                                </div>
                            </div>

                            <div class="text-left md:text-right w-full md:w-auto mt-2 md:mt-0">
                                <p><?php echo "Generated " . date("j F Y"); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="flex w-full justify-between" style="position: absolute;bottom:-5px">
                        <svg viewBox="0 0 660 30" width="55%" height="30">
                            <polygon points="0,0 528,0 660,30 0,30" fill="#4CAF50" />
                        </svg>

                        <svg viewBox="0 0 300 30" width="25%" height="30">
                            <polygon points="75,0 300,0 300,30 0,30" fill="#F2B01E" />
                        </svg>
                    </div>
                </main>
            <?php endif ?>
        </div>
    </div>

    <script>
        // Mobile menu toggle
        document.getElementById('menuToggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
            document.getElementById('overlay').classList.toggle('active');
        });

        document.getElementById('overlay').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.remove('active');
            this.classList.remove('active');
        });

        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                const targetId = this.getAttribute('href');
                if (targetId === '#') return;

                const targetElement = document.querySelector(targetId);
                if (targetElement) {
                    document.querySelector('.sidebar').classList.remove('active');
                    document.getElementById('overlay').classList.remove('active');

                    const headerOffset = 80;
                    const elementPosition = targetElement.getBoundingClientRect().top;
                    const offsetPosition = elementPosition + window.pageYOffset - headerOffset;

                    window.scrollTo({
                        top: offsetPosition,
                        behavior: 'smooth'
                    });
                }
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            function cleanTextNodes(node) {
                if (node.nodeType === 3) {
                    node.textContent = node.textContent.replace(/\*\*/g, '');
                } else if (node.nodeType === 1) {
                    if (node.tagName === 'INPUT' || node.tagName === 'TEXTAREA') {
                        node.value = node.value.replace(/\*\*/g, '');
                    }
                    node.childNodes.forEach(cleanTextNodes);
                }
            }
            cleanTextNodes(document.body);
        });

        <?php if (!$report && $reportError): ?>
            setTimeout(function() {
                window.location.reload();
            }, 5000);
        <?php endif; ?>

        let cachedPdfBlob = null;
        let generating = false;

        async function preparePDF() {
            if (cachedPdfBlob || generating) return;

            generating = true;

            const {
                jsPDF
            } = window.jspdf;
            const element = document.getElementById("pdf-report");

            document.body.classList.add("pdf-mode");
            await document.fonts.ready;
            await new Promise(r => setTimeout(r, 300));

            const canvas = await html2canvas(element, {
                scale: 1.5,
                useCORS: true,
                backgroundColor: "#ffffff",
                windowWidth: 1200
            });

            document.body.classList.remove("pdf-mode");

            const imgData = canvas.toDataURL("image/jpeg", 0.85);
            const imgWidth = 210; // A4 width in mm
            const imgHeight = (canvas.height * imgWidth) / canvas.width;

            const pdf = new jsPDF({
                unit: "mm",
                format: "a4",
                orientation: "portrait"
            });

            // Calculate how many A4 pages we need
            const pageHeight = 297; // A4 height in mm
            let heightLeft = imgHeight;
            let position = 0;

            // First page
            pdf.addImage(imgData, "JPEG", 0, position, imgWidth, imgHeight);
            heightLeft -= pageHeight;

            // Add subsequent pages if content exceeds one page
            while (heightLeft > 0) {
                position = position - pageHeight;
                pdf.addPage();
                pdf.addImage(imgData, "JPEG", 0, position, imgWidth, imgHeight);
                heightLeft -= pageHeight;
            }

            cachedPdfBlob = pdf.output("blob");
            generating = false;
        }

        document.getElementById("downloadPdf").addEventListener("click", async () => {
            if (!cachedPdfBlob) await preparePDF();

            const url = URL.createObjectURL(cachedPdfBlob);
            const a = document.createElement("a");
            const studentName = "<?php echo htmlspecialchars($full_name, ENT_QUOTES); ?>";
            a.href = url;
            a.download = `comprehensive-career-assessment-report-${studentName}.pdf`;
            a.click();
        });

        document.getElementById("shareBtn").addEventListener("click", async () => {
            if (!navigator.share) {
                alert("Sharing not supported on this browser");
                return;
            }

            if (!cachedPdfBlob) await preparePDF();

            const file = new File([cachedPdfBlob], "report.pdf", {
                type: "application/pdf",
            });

            await navigator.share({
                files: [file],
                title: "My Report",
            });
        });

        async function sendReportToAdmin() {
            if (!cachedPdfBlob) await preparePDF();

            const formData = new FormData();
            formData.append('pdf', cachedPdfBlob, 'report.pdf');
            formData.append('report_type', 'Assessment Report'); // change per page

            try {
                const res = await fetch('inc/send-report.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (!data.success) console.warn('Report email failed to send');
            } catch (err) {
                console.error('Failed to send report:', err);
            }
        }

        window.addEventListener("load", () => {
            setTimeout(async () => {
                await preparePDF();
                await sendReportToAdmin();
            }, 1000);
        });
    </script>
</body>

</html>