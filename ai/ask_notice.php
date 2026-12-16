<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

require_once __DIR__ . "/../config/config.php";
require_once __DIR__ . "/python_bridge.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Only POST requests are allowed"
    ]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$question = trim($data["question"] ?? "");
$docText = trim($data["document_text"] ?? $data["raw_ocr_text"] ?? "");
$docTitle = trim($data["document_title"] ?? "Notice");

if ($question === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Question is required"
    ]);
    exit;
}

if ($docText === "") {
    // If no explicit document text passed, provide helpful guidance
    echo json_encode([
        "success" => true,
        "answer" => "Please scan or upload this notice document so I can read all details, dates, requirements, and penalties for you.",
        "source" => "general_assistant"
    ]);
    exit;
}

// -------------------------------------------------------------
// Optional: External AI Provider (e.g. Gemini API if configured)
// -------------------------------------------------------------
$geminiApiKey = defined("GEMINI_API_KEY") ? GEMINI_API_KEY : (getenv("GEMINI_API_KEY") ?: "");
$aiAnswer = null;
$aiSource = "notice_intelligence_engine";

if (!empty($geminiApiKey)) {
    $prompt = "You are Notice2Action AI Assistant. Answer the user's question clearly and concisely based ONLY on the following official notice document.\n\n"
            . "Document Title: {$docTitle}\n\n"
            . "Document Text:\n{$docText}\n\n"
            . "User Question: {$question}\n\n"
            . "Provide a direct, practical, and easy-to-understand answer:";

    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . urlencode($geminiApiKey);
    $payload = json_encode([
        "contents" => [
            [
                "parts" => [
                    ["text" => $prompt]
                ]
            ]
        ]
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_TIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $geminiResponse = curl_exec($ch);
    $geminiError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$geminiError && $httpCode === 200 && $geminiResponse) {
        $resJson = json_decode($geminiResponse, true);
        $extractedText = $resJson["candidates"][0]["content"]["parts"][0]["text"] ?? "";
        if (!empty(trim($extractedText))) {
            $aiAnswer = trim($extractedText);
            $aiSource = "gemini_ai";
        }
    }
}

// -------------------------------------------------------------
// Python AI Engine (invoked via PHP)
// -------------------------------------------------------------
if ($aiAnswer === null) {
    $pyAsk = call_python_ai([
        "mode" => "ask",
        "question" => $question,
        "document_title" => $docTitle,
        "document_text" => $docText
    ]);
    if (is_array($pyAsk) && !empty($pyAsk["success"]) && !empty($pyAsk["answer"])) {
        $aiAnswer = trim((string) $pyAsk["answer"]);
        $aiSource = "python-nlp";
    }
}

// -------------------------------------------------------------
// Built-in Intelligent Natural Language NLP Notice Engine (Zero Dependency)
// -------------------------------------------------------------
if ($aiAnswer === null) {
    $qLower = strtolower($question);
    $lines = preg_split('/[\r\n]+/', $docText);
    $sentences = preg_split('/(?<=[.?!])\s+/', $docText);

    // 1. Deadline / When / Date questions
    if (strpos($qLower, "when") !== false || strpos($qLower, "deadline") !== false || strpos($qLower, "due") !== false || strpos($qLower, "date") !== false || strpos($qLower, "time") !== false) {
        $foundDates = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(\d{1,2}[\/\-\.\s]+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*[\/\-\.\s]+\d{2,4}|\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4})\b/i', $line, $m)) {
                $foundDates[] = trim($line);
            }
        }
        if (!empty($foundDates)) {
            $aiAnswer = "According to this notice, the key deadline/date mentioned is:\n• " . implode("\n• ", array_slice($foundDates, 0, 3));
        } else {
            $aiAnswer = "The document does not explicitly specify an exact calendar date. Please check with the issuing authority as soon as possible.";
        }
    }

    // 2. Fine / Penalty / Consequences
    elseif (strpos($qLower, "fine") !== false || strpos($qLower, "penalty") !== false || strpos($qLower, "fee") !== false || strpos($qLower, "cost") !== false || strpos($qLower, "happen") !== false) {
        $penaltyLines = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(fine|penalty|fee|charge|rs\.?|inr|\$|\€|\£|legal|court|arrest|disconnect|late fee)\b/i', $line)) {
                $penaltyLines[] = trim($line);
            }
        }
        if (!empty($penaltyLines)) {
            $aiAnswer = "Regarding penalties or charges, the document specifies:\n• " . implode("\n• ", array_slice($penaltyLines, 0, 3));
        } else {
            $aiAnswer = "No late fine or financial penalty was explicitly detected in this notice. However, prompt completion is advised to avoid any disruption.";
        }
    }

    // 3. Required Documents / Enclosures / What to bring
    elseif (strpos($qLower, "document") !== false || strpos($qLower, "bring") !== false || strpos($qLower, "submit") !== false || strpos($qLower, "attach") !== false || strpos($qLower, "enclosure") !== false || strpos($qLower, "need") !== false) {
        $docMatches = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(attach|submit|copy|original|certificate|id proof|aadhaar|pan|marksheet|form|receipt|photo)\b/i', $line)) {
                $docMatches[] = trim($line);
            }
        }
        if (!empty($docMatches)) {
            $aiAnswer = "Required documents and submission items identified in this notice:\n• " . implode("\n• ", array_slice($docMatches, 0, 4));
        } else {
            $aiAnswer = "No specific enclosure or document list was explicitly listed. Bring your identification proof and a printed copy of this notice.";
        }
    }

    // 4. Who issued it / Authority / Contact
    elseif (strpos($qLower, "who") !== false || strpos($qLower, "authority") !== false || strpos($qLower, "contact") !== false || strpos($qLower, "department") !== false || strpos($qLower, "where") !== false) {
        $authLines = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(department|ministry|board|university|commissioner|officer|secretariat|office|authority|bank|corporation|ltd|pvt)\b/i', $line)) {
                $authLines[] = trim($line);
            }
        }
        if (!empty($authLines)) {
            $aiAnswer = "Issuing authority / department identified:\n• " . implode("\n• ", array_slice($authLines, 0, 2));
        } else {
            $aiAnswer = "This document appears to be issued by: " . htmlspecialchars($docTitle);
        }
    }

    // 5. Eligibility / Contact / General Free-form Question Scoring
    elseif (strpos($qLower, "eligib") !== false || strpos($qLower, "criteria") !== false || strpos($qLower, "who can") !== false || strpos($qLower, "qualif") !== false) {
        $eligLines = [];
        foreach ($lines as $line) {
            if (preg_match('/\b(eligib|only for|students of|final year|semester|cgpa|percentage|must have|criteria)\b/i', $line)) {
                $eligLines[] = trim($line);
            }
        }
        $aiAnswer = !empty($eligLines)
            ? "Eligibility / conditions from the notice:\n• " . implode("\n• ", array_slice($eligLines, 0, 3))
            : "Not mentioned in the notice.";
    }
    elseif (strpos($qLower, "contact") !== false || strpos($qLower, "email") !== false || strpos($qLower, "phone") !== false || strpos($qLower, "helpline") !== false) {
        $contactLines = [];
        foreach ($lines as $line) {
            if (preg_match('/(@|\b(phone|tel|contact|helpline)\b|\b\d{10}\b)/i', $line)) {
                $contactLines[] = trim($line);
            }
        }
        $aiAnswer = !empty($contactLines)
            ? "Contact details in the notice:\n• " . implode("\n• ", array_slice($contactLines, 0, 3))
            : "Not mentioned in the notice.";
    }
    else {
        $stopWords = ["what", "when", "where", "which", "who", "whom", "whose", "why", "how", "this", "that", "these", "those", "there", "here", "about", "with", "from", "have", "has", "had", "does", "did", "will", "would", "should", "could", "please", "tell", "document", "notice", "file", "they", "their", "them", "your", "you", "can", "are", "for", "the", "and", "any", "into", "need", "is", "am", "was", "were", "be", "been", "being", "do", "in", "on", "at", "to", "of", "it", "its", "or", "as", "by", "if", "an", "my", "me", "we", "us", "so", "not", "but", "all", "get", "got", "let", "per", "via", "also"];
        $shortDomain = ["id", "cv", "ug", "pg", "rs"];
        $rawTokens = preg_split('/\s+/', trim(preg_replace('/[^a-z0-9 ]/', ' ', $qLower)));
        $qWords = array_values(array_filter($rawTokens, function($w) use ($stopWords, $shortDomain) {
            return (strlen($w) >= 3 || in_array($w, $shortDomain, true)) && !in_array($w, $stopWords, true);
        }));

        $searchable = array_values(array_unique(array_merge($sentences, $lines)));
        $bestMatches = [];
        foreach ($searchable as $cand) {
            $cClean = trim($cand);
            if (strlen($cClean) < 8) continue;
            $cLower = strtolower($cClean);
            $score = 0;
            foreach ($qWords as $w) {
                if (preg_match('/\b' . preg_quote($w, '/') . '\b/', $cLower)) {
                    $score += 3;
                } elseif (strpos($cLower, $w) !== false) {
                    $score += 1;
                }
            }
            if ($score > 0) {
                $bestMatches[] = ["text" => $cClean, "score" => $score];
            }
        }

        if (!empty($bestMatches)) {
            usort($bestMatches, function($a, $b) { return $b["score"] - $a["score"]; });
            $top = array_slice($bestMatches, 0, 3);
            $aiAnswer = "From the notice:\n• " . implode("\n• ", array_column($top, "text"));
        } else {
            $aiAnswer = "Not mentioned in the notice.";
        }
    }
}

// Ensure database table for notice Q&A history exists
$conn->query("CREATE TABLE IF NOT EXISTS notice_chat_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT 0,
    document_title VARCHAR(255) DEFAULT '',
    question TEXT NOT NULL,
    answer TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$userId = (int)($data["user_id"] ?? 0);
$saveStmt = $conn->prepare("INSERT INTO notice_chat_logs (user_id, document_title, question, answer) VALUES (?, ?, ?, ?)");
if ($saveStmt) {
    $saveStmt->bind_param("isss", $userId, $docTitle, $question, $aiAnswer);
    $saveStmt->execute();
    $saveStmt->close();
}

http_response_code(200);
echo json_encode([
    "success" => true,
    "question" => $question,
    "answer" => $aiAnswer,
    "document_title" => $docTitle,
    "source" => $aiSource
], JSON_UNESCAPED_UNICODE);

$conn->close();
