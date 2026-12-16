#!/usr/bin/env python3
"""
Notice2Action Python AI Engine
Provides plain-language simplification, multi-section report summarization,
Tamil explanation generation, action/deadline/document extraction, and
grounded free-form Q&A. Invoked by PHP via STDIN/STDOUT JSON.
"""

from __future__ import annotations

import json
import re
import sys
from typing import Any, Dict, List, Tuple


STOP_WORDS = {
    "what", "when", "where", "which", "who", "whom", "whose", "why", "how",
    "this", "that", "these", "those", "there", "here", "about", "with", "from",
    "have", "has", "had", "does", "did", "will", "would", "should", "could",
    "please", "tell", "document", "notice", "file", "they", "their", "them",
    "your", "you", "can", "are", "for", "the", "and", "any", "into", "need",
    "is", "am", "was", "were", "be", "been", "being", "do", "in", "on", "at",
    "to", "of", "it", "its", "or", "as", "by", "if", "an", "my", "me", "we",
    "us", "so", "not", "but", "all", "get", "got", "let", "per", "via", "also",
}
SHORT_DOMAIN_TERMS = {"id", "cv", "ug", "pg", "rs"}

PLAIN_REPLACEMENTS: List[Tuple[re.Pattern[str], str]] = [
    (re.compile(r"\bare hereby informed(?: that)?\b", re.I), "should note:"),
    (re.compile(r"\bis hereby notified(?: that)?\b", re.I), "notes:"),
    (re.compile(r"\bhereby\b", re.I), ""),
    (re.compile(r"\bin accordance with\b", re.I), "following"),
    (re.compile(r"\bprior to\b", re.I), "before"),
    (re.compile(r"\bsubsequent to\b", re.I), "after"),
    (re.compile(r"\baforementioned\b", re.I), "above"),
    (re.compile(r"\bcommence\b", re.I), "start"),
    (re.compile(r"\bremit\b", re.I), "pay"),
    (re.compile(r"\bmandatory\b", re.I), "required"),
    (re.compile(r"\bexpedite\b", re.I), "complete quickly"),
    (re.compile(r"\bundergo\b", re.I), "get"),
    (re.compile(r"\bconsult with\b", re.I), "consult"),
]

TAMIL_PHRASE_MAP: List[Tuple[re.Pattern[str], str]] = [
    (re.compile(r"\bfinal-year students\b|\bfinal year students\b", re.I), "இறுதி ஆண்டு மாணவர்கள்"),
    (re.compile(r"\ball students\b", re.I), "அனைத்து மாணவர்களும்"),
    (re.compile(r"\bstudents\b", re.I), "மாணவர்கள்"),
    (re.compile(r"\bpatients?\b", re.I), "நோயாளி"),
    (re.compile(r"\bexamination fee\b|\bexam fee\b", re.I), "தேர்வுக் கட்டணம்"),
    (re.compile(r"\btuition fee\b", re.I), "கல்விக் கட்டணம்"),
    (re.compile(r"\bfee receipt\b", re.I), "கட்டண ரசீது"),
    (re.compile(r"\bfee\b", re.I), "கட்டணம்"),
    (re.compile(r"\bblood glucose\b|\bglucose\b", re.I), "இரத்த சர்க்கரை அளவு"),
    (re.compile(r"\bblood test\b", re.I), "இரத்தப் பரிசோதனை"),
    (re.compile(r"\blab test\b", re.I), "ஆய்வகப் பரிசோதனை"),
    (re.compile(r"\belevated above normal range\b|\belevated\b", re.I), "இயல்பை விட அதிகமாக உள்ளது"),
    (re.compile(r"\bnormal range\b", re.I), "இயல்பான அளவு"),
    (re.compile(r"\bfollow-up review\b|\bfollow-up\b|\bfollow up\b", re.I), "தொடர் பரிசோதனை"),
    (re.compile(r"\bconsult your physician\b|\bconsult your doctor\b|\bconsult\b", re.I), "மருத்துவரை அணுகவும்"),
    (re.compile(r"\bapplication form\b", re.I), "விண்ணப்பப் படிவம்"),
    (re.compile(r"\bhall ticket\b|\badmit card\b", re.I), "ஹால் டிக்கெட்"),
    (re.compile(r"\baadhaar\b|\baadhar\b", re.I), "ஆதார் அட்டை"),
    (re.compile(r"\bid proof\b|\bidentity card\b", re.I), "அடையாள அட்டை"),
    (re.compile(r"\bpassport size photograph\b|\bphotograph\b|\bphoto\b", re.I), "புகைப்படம்"),
    (re.compile(r"\breceipt\b", re.I), "ரசீது"),
    (re.compile(r"\bon or before\b|\bbefore\b", re.I), "முன்பாக"),
    (re.compile(r"\blast date\b|\bdeadline\b", re.I), "கடைசி தேதி"),
    (re.compile(r"\bsubmit\b", re.I), "சமர்ப்பிக்கவும்"),
    (re.compile(r"\bpay\b", re.I), "செலுத்தவும்"),
    (re.compile(r"\bupload\b", re.I), "பதிவேற்றவும்"),
    (re.compile(r"\bregister\b", re.I), "பதிவு செய்யவும்"),
    (re.compile(r"\battend\b", re.I), "கலந்து கொள்ளவும்"),
    (re.compile(r"\bverify\b", re.I), "சரிபார்க்கவும்"),
    (re.compile(r"\bdownload\b", re.I), "பதிவிறக்கவும்"),
    (re.compile(r"\bbring\b|\bcarry\b", re.I), "எடுத்துச் செல்லவும்"),
    (re.compile(r"\brecommended\b|\badvised\b", re.I), "பரிந்துரைக்கப்படுகிறது"),
    (re.compile(r"\bfor verification\b", re.I), "சரிபார்ப்பிற்காக"),
    (re.compile(r"\bfor confirmation\b", re.I), "உறுதிப்படுத்தலுக்காக"),
]


def simplify_plain(text: str) -> str:
    out = text.strip()
    for pat, repl in PLAIN_REPLACEMENTS:
        out = pat.sub(repl, out)
    out = re.sub(r"\s{2,}", " ", out).strip(" :-•\t")
    return out


def translate_to_tamil(text: str) -> str:
    out = text
    for pat, ta in TAMIL_PHRASE_MAP:
        out = pat.sub(ta, out)
    return re.sub(r"\s{2,}", " ", out).strip()


def translate_category_to_tamil(category: str) -> str:
    low = category.lower()
    if "medical" in low:
        return "மருத்துவ / ஆய்வக அறிக்கை"
    if "fee" in low:
        return "கட்டண விவரம் & நிலுவை"
    if "exam" in low:
        return "தேர்வு & அட்டவணை"
    if "admission" in low:
        return "சேர்க்கை & பதிவு"
    if "holiday" in low:
        return "விடுமுறை & சுற்றறிக்கை"
    if "project" in low:
        return "கல்வித் திட்டம் & நிகழ்வு"
    if "placement" in low:
        return "வேலைவாய்ப்பு & நேர்காணல்"
    return "அதிகாரப்பூர்வ அறிவிப்பு"


def extract_dates(text: str) -> List[str]:
    patterns = [
        r"\b\d{1,2}(?:st|nd|rd|th)?\s+(?:January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*,?\s+\d{2,4}\b",
        r"\b(?:January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+\d{1,2}(?:st|nd|rd|th)?,?\s+\d{2,4}\b",
        r"\b\d{4}-\d{1,2}-\d{1,2}\b",
        r"\b\d{1,2}[./-]\d{1,2}[./-]\d{2,4}\b",
        r"\b\d{1,2}(?:st|nd|rd|th)?\s+(?:January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\b",
    ]
    found: List[str] = []
    seen = set()
    for pat in patterns:
        for m in re.finditer(pat, text, flags=re.I):
            val = m.group(0).strip()
            if val.lower() not in seen:
                seen.add(val.lower())
                found.append(val)
    return found


def extract_required_docs(lines: List[str]) -> List[str]:
    doc_rules = [
        ("ID Proof / Identity Card", ["id proof", "id card", "student id", "identity", "voter id", "aadhaar", "aadhar", "pan card", "passport"]),
        ("Original Notice / Bill Copy", ["original", "copy of notice", "bill", "invoice", "receipt", "challan"]),
        ("Payment / Fee Receipt", ["fee receipt", "payment proof", "counterfoil", "bank statement", "transaction receipt"]),
        ("Passport Size Photograph", ["photo", "photograph", "passport size"]),
        ("Educational Certificates / Marksheet", ["marksheet", "mark sheet", "degree", "diploma", "certificate", "transcript", "transfer certificate", "bonafide"]),
        ("Completed Application / Consent Form", ["application form", "filled form", "annexure", "declaration", "consent form", "undertaking"]),
        ("Hall Ticket / Admit Card", ["hall ticket", "admit card"]),
        ("No Objection Certificate (NOC)", ["no objection", "noc"]),
        ("Resume / CV", ["resume", "curriculum vitae", "cv"]),
    ]
    checklist: List[str] = []
    for line in lines:
        low = line.lower()
        for label, triggers in doc_rules:
            if any(t in low for t in triggers) and label not in checklist:
                checklist.append(label)
    return checklist[:6]


def detect_category(text: str, title_hint: str) -> str:
    low = f"{text} {title_hint}".lower()
    if any(k in low for k in ["patient", "diagnosis", "hemoglobin", "cholesterol", "glucose", "blood test", "lab report", "pathology", "radiology", "ecg", "mri", "x-ray", "prescription", "physician"]):
        return "Medical & Lab Report"
    if any(k in low for k in ["fee", "tuition", "dues", "bill", "invoice", "receipt", "fine", "arrears", "challan", "payment"]):
        return "Official Fee Bill & Dues"
    if any(k in low for k in ["exam", "test", "semester", "timetable", "hall ticket", "admit card", "schedule"]):
        return "Examination & Schedule"
    if any(k in low for k in ["admission", "enrollment", "counseling", "allotment", "seat"]):
        return "Admission & Enrollment"
    if any(k in low for k in ["holiday", "leave", "closed", "closure", "vacation", "festival"]):
        return "Institutional Holiday & Circular"
    if any(k in low for k in ["project", "proposal", "hackathon", "workshop", "seminar", "conference", "prototype"]):
        return "Academic Project & Event"
    if any(k in low for k in ["placement", "interview", "recruitment", "internship", "job"]):
        return "Placement & Career Notice"
    return "Official Notice & Directive"


def analyze_notice(payload: Dict[str, Any]) -> Dict[str, Any]:
    ocr_text = str(payload.get("document_text") or payload.get("raw_ocr_text") or "").strip()
    title_hint = str(payload.get("document_title") or "Notice Document").strip()
    if not ocr_text:
        return {
            "success": True,
            "engine": "python-nlp",
            "document_title": title_hint,
            "category": "Official Notice & Directive",
            "issuing_authority": "Administrative Office",
            "primary_deadline": "",
            "what_is_it_about": "Not mentioned in the notice (unreadable or empty file; no text could be extracted).",
            "tamil_explanation": "அறிவிப்பில் குறிப்பிடப்படவில்லை (கோப்பு தெளிவாக இல்லை அல்லது உரை பிரித்தெடுக்க முடியவில்லை).",
            "actions": [],
            "tamil_actions": [],
            "required_documents": [],
        }

    raw_lines = [
        l.strip()
        for l in ocr_text.splitlines()
        if len(l.strip()) > 2 and not l.strip().startswith("---") and not l.strip().startswith("===") and not l.strip().lower().startswith("page ")
    ]

    subject_match = None
    for line in raw_lines:
        m = re.match(r"^(?:Sub|Subject|Regarding|Circular|Notice|Notification|Order)[\s.:-]+(.*)", line, re.I)
        if m and 5 <= len(m.group(1).strip()) <= 90:
            subject_match = m.group(1).strip()
            break
    doc_title = subject_match or (raw_lines[0][:75] if raw_lines else title_hint)

    authority = "Administrative Office"
    auth_keys = ["office of", "department of", "government of", "ministry of", "controller of", "dean", "principal", "registrar", "university", "college", "hospital", "bank", "institute", "authority"]
    for line in raw_lines[:12]:
        if any(k in line.lower() for k in auth_keys):
            authority = line[:55]
            break

    category = detect_category(ocr_text, title_hint)
    dates = extract_dates(ocr_text)
    primary_deadline = dates[0] if dates else ""

    sentences: List[str] = []
    for line in raw_lines:
        for seg in re.split(r"(?<=[.!?])\s+", line):
            s = seg.strip()
            if len(s) >= 10:
                sentences.append(s)
    if not sentences:
        sentences = raw_lines

    informative = [
        s for s in sentences
        if 10 <= len(s) <= 280 and not s.lower().startswith(("tel", "phone", "email", "www.", "http", "ref"))
    ]

    signal_words = [
        "hereby", "inform", "notif", "request", "direct", "conduct", "attend",
        "submit", "pay", "schedul", "regard", "held on", "closed", "holiday",
        "deadline", "fee", "exam", "summary", "conclusion", "impression",
        "finding", "result", "recommend", "advis", "elevated", "abnormal",
        "normal", "follow-up", "follow up", "test", "report", "eligib",
        "requir", "must", "should",
    ]
    scored: List[Tuple[int, str, int]] = []
    for idx, line in enumerate(informative):
        low = line.lower()
        sc = sum(2 for k in signal_words if k in low)
        if idx < 5:
            sc += 1
        if 25 <= len(line) <= 180:
            sc += 1
        scored.append((idx, line, sc))

    bucket_count = 4 if len(informative) > 15 else 1
    bucket_size = max(1, (len(informative) + bucket_count - 1) // bucket_count)
    bucket_top = []
    for b in range(bucket_count):
        part = [x for x in scored[b * bucket_size : (b + 1) * bucket_size] if x[2] > 0]
        if part:
            bucket_top.append(max(part, key=lambda x: x[2]))

    pool = bucket_top + sorted([x for x in scored if x[2] > 0], key=lambda x: x[2], reverse=True)
    points: List[str] = []
    seen_norm = set()
    for _, sent, _ in pool:
        if len(points) >= 5:
            break
        simple = simplify_plain(sent)
        norm = simple.lower()[:45]
        if len(simple) >= 10 and norm not in seen_norm:
            seen_norm.add(norm)
            points.append(simple)

    if not points:
        for line in (informative or raw_lines)[:3]:
            simple = simplify_plain(line)
            if simple:
                points.append(simple)

    header = f"Simple Note ({authority} — {doc_title}):" if authority != "Administrative Office" else f"Simple Note ({doc_title}):"
    what_is_it_about = header + "\n" + "\n".join(f"• {p}" for p in points)
    if len(what_is_it_about) > 760:
        what_is_it_about = what_is_it_about[:757].rstrip() + "..."

    req_docs = extract_required_docs(raw_lines)

    ta_lines = [f"எளிய குறிப்பு ({translate_category_to_tamil(category)}): '{doc_title}'"]
    if authority != "Administrative Office":
        ta_lines.append(f"வெளியிட்டவர்: {authority}")
    ta_lines.extend(f"• {translate_to_tamil(p)}" for p in points[:4])
    if primary_deadline:
        ta_lines.append(f"கடைசி தேதி: {primary_deadline}")
    if req_docs:
        ta_lines.append("தேவையான ஆவணங்கள்: " + ", ".join(translate_to_tamil(d) for d in req_docs))
    tamil_explanation = "\n".join(ta_lines)

    action_verbs = [
        "submit", "pay", "upload", "register", "attend", "verify", "download",
        "fill", "apply", "check", "report", "send", "collect", "bring",
        "complete", "confirm", "review", "meet", "contact", "inform", "note",
        "visit", "ensure", "clear", "forward", "present", "remit", "deposit",
        "undergo", "consult", "monitor", "repeat", "retest", "schedule",
        "book", "renew", "update", "fix", "repair", "replace", "rectify",
        "avoid", "follow", "maintain", "carry",
    ]
    action_phrases = [
        "get a ", "get the ", "get your ", "get tested", "get checked",
        "blood test", "lab test", "diagnostic test", "take the test",
        "follow-up", "follow up", "checkup", "check-up",
        "recommended", "advised to", "suggested to", "need to", "required to",
        "must ", "should ", "take medication", "take medicine",
    ]
    verb_pat = re.compile(r"\b(?:" + "|".join(re.escape(v) for v in action_verbs) + r")\b", re.I)

    actions_out: List[Dict[str, str]] = []
    tamil_actions: List[str] = []
    seen_act = set()
    for line in sentences:
        if len(actions_out) >= 6:
            break
        low = line.lower()
        if not (8 <= len(line) <= 280):
            continue
        if not (verb_pat.search(low) or any(p in low for p in action_phrases)):
            continue
        norm = low[:50]
        if norm in seen_act:
            continue
        seen_act.add(norm)
        clean_line = simplify_plain(line)
        title = (clean_line[:55] + "...") if len(clean_line) > 55 else clean_line
        line_date = next((d for d in dates if d.lower() in low), "")
        is_dl = any(k in low for k in ["before", "deadline", "submit", "pay", "last date", "due"])
        task_date = line_date or (primary_deadline if is_dl else "")
        priority = "High" if any(k in low for k in ["urgent", "immediate", "elevated", "penalty", "fine", "last date"]) or len(actions_out) == 0 else "Medium"
        actions_out.append({
            "title": title,
            "description": clean_line,
            "date_time": task_date,
            "priority": priority,
            "status_text": "Extracted by Python AI" if task_date else "Action / Recommendation from report",
            "quote": f'"{line}"',
        })
        ta_act = translate_to_tamil(clean_line)
        tamil_actions.append(f"{ta_act} (கடைசி தேதி: {task_date})" if task_date else ta_act)

    return {
        "success": True,
        "engine": "python-nlp",
        "document_title": doc_title,
        "category": category,
        "issuing_authority": authority,
        "primary_deadline": primary_deadline,
        "what_is_it_about": what_is_it_about,
        "tamil_explanation": tamil_explanation,
        "actions": actions_out,
        "tamil_actions": tamil_actions,
        "required_documents": req_docs,
    }


def ask_notice(payload: Dict[str, Any]) -> Dict[str, Any]:
    question = str(payload.get("question") or "").strip()
    doc_text = str(payload.get("document_text") or payload.get("raw_ocr_text") or "").strip()
    if not question:
        return {"success": False, "message": "Question is required"}
    if not doc_text:
        return {
            "success": True,
            "engine": "python-nlp",
            "answer": "Please scan or upload this notice document so I can analyze it for you.",
        }

    q = question.lower()
    analysis = analyze_notice(payload)
    lines = [l.strip() for l in doc_text.splitlines() if l.strip()]

    if any(k in q for k in ["tamil", "தமிழ்"]):
        return {"success": True, "engine": "python-nlp", "answer": analysis["tamil_explanation"]}

    if any(k in q for k in ["deadline", "due date", "by when", "last date", "when"]):
        dl = analysis["primary_deadline"]
        ans = f"The deadline in this document is {dl}." if dl else "Not mentioned in the notice."
        return {"success": True, "engine": "python-nlp", "answer": ans}

    if any(k in q for k in ["document", "bring", "attach", "enclosure", "certificate", "id proof"]):
        docs = analysis["required_documents"]
        if docs:
            return {
                "success": True,
                "engine": "python-nlp",
                "answer": "Required documents identified:\n" + "\n".join(f"• {d}" for d in docs),
            }
        return {"success": True, "engine": "python-nlp", "answer": "Not mentioned in the notice."}

    if any(k in q for k in ["action", "what should i do", "to do", "steps", "task", "how to", "apply", "process"]):
        acts = analysis["actions"]
        if acts:
            items = "\n".join(
                f"• {a['title']} (Due: {a['date_time']})" if a["date_time"] else f"• {a['title']}"
                for a in acts
            )
            return {"success": True, "engine": "python-nlp", "answer": f"Here are the actions identified:\n{items}"}
        return {"success": True, "engine": "python-nlp", "answer": "Not mentioned in the notice."}

    if any(k in q for k in ["summary", "what is this", "about", "explain", "purpose"]):
        return {"success": True, "engine": "python-nlp", "answer": analysis["what_is_it_about"]}

    if any(k in q for k in ["eligib", "criteria", "who can", "qualif"]):
        hits = [l for l in lines if re.search(r"\b(eligib|only for|students of|final[- ]year|semester|cgpa|percentage|must have)\b", l, re.I)]
        ans = ("Eligibility / conditions:\n" + "\n".join(f"• {h}" for h in hits[:3])) if hits else "Not mentioned in the notice."
        return {"success": True, "engine": "python-nlp", "answer": ans}

    if any(k in q for k in ["fee", "cost", "amount", "pay", "fine", "penalty", "price"]):
        hits = [l for l in lines if any(k in l.lower() for k in ["fee", "rs", "inr", "₹", "amount", "pay", "fine", "penalty"])]
        ans = ("Payment & fee details:\n" + "\n".join(f"• {h}" for h in hits[:3])) if hits else "Not mentioned in the notice."
        return {"success": True, "engine": "python-nlp", "answer": ans}

    if any(k in q for k in ["contact", "email", "phone", "call", "helpline"]):
        hits = [l for l in lines if "@" in l or re.search(r"\b(phone|tel|contact|helpline)\b|\b\d{10}\b", l, re.I)]
        ans = ("Contact details:\n" + "\n".join(f"• {h}" for h in hits[:3])) if hits else "Not mentioned in the notice."
        return {"success": True, "engine": "python-nlp", "answer": ans}

    tokens = [
        w for w in re.sub(r"[^a-z0-9\s]", " ", q).split()
        if (len(w) >= 3 or w in SHORT_DOMAIN_TERMS) and w not in STOP_WORDS
    ]
    scored: List[Tuple[str, int]] = []
    for cand in lines:
        c_low = cand.lower()
        sc = 0
        for kw in tokens:
            if re.search(r"\b" + re.escape(kw) + r"\b", c_low):
                sc += 3
            elif kw in c_low:
                sc += 1
        if sc > 0:
            scored.append((cand, sc))
    scored.sort(key=lambda x: x[1], reverse=True)
    if scored:
        return {
            "success": True,
            "engine": "python-nlp",
            "answer": "From the notice:\n" + "\n".join(f"• {x[0]}" for x in scored[:3]),
        }
    return {"success": True, "engine": "python-nlp", "answer": "Not mentioned in the notice."}


def main() -> None:
    if hasattr(sys.stdin, "reconfigure"):
        sys.stdin.reconfigure(encoding="utf-8")
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8")

    raw = sys.stdin.read().strip()
    if not raw:
        print(json.dumps({"success": False, "message": "Empty input"}))
        return

    payload = json.loads(raw)
    mode = str(payload.get("mode") or "analyze").lower()
    if mode in ("classify", "analyze_document", "ask_document", "compare", "ocr"):
        from multi_doc_ai import (
            classify_document,
            analyze_document_by_type,
            ask_document_with_evidence,
            compare_documents,
            extract_ocr_from_file,
        )
        dispatch = {
            "classify": classify_document,
            "analyze_document": analyze_document_by_type,
            "ask_document": ask_document_with_evidence,
            "compare": compare_documents,
            "ocr": extract_ocr_from_file,
        }
        result = dispatch[mode](payload)
    else:
        result = ask_notice(payload) if mode == "ask" else analyze_notice(payload)
    print(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    main()
