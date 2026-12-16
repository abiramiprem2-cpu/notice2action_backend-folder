#!/usr/bin/env python3
"""
Multi-Document AI Engine for Notice2Action.
Supports 6 document domains: Medical, Bank, Insurance, Education, Legal, Notices.
Provides classification with confidence, domain-specific analysis, evidence-grounded Q&A,
document comparison, and optional server-side file text extraction.
"""

from __future__ import annotations

import os
import re
from typing import Any, Dict, List, Tuple


CATEGORIES = ["Medical", "Bank", "Insurance", "Education", "Legal", "Notices"]

CATEGORY_KEYWORDS: Dict[str, List[Tuple[str, int]]] = {
    "Medical": [
        ("patient", 3), ("diagnosis", 4), ("hemoglobin", 4), ("glucose", 4),
        ("cholesterol", 4), ("blood test", 4), ("lab report", 4), ("pathology", 4),
        ("radiology", 4), ("prescription", 4), ("physician", 3), ("doctor", 2),
        ("hospital", 2), ("clinic", 2), ("mg/dl", 4), ("mmol", 3), ("mri", 3),
        ("x-ray", 3), ("ecg", 3), ("platelet", 4), ("wbc", 4), ("rbc", 4),
        ("thyroid", 4), ("tsh", 4), ("hba1c", 4), ("creatinine", 4), ("bp", 2),
        ("normal range", 3), ("reference range", 3), ("follow-up", 2), ("dosage", 3),
    ],
    "Bank": [
        ("bank statement", 5), ("account statement", 5), ("account number", 4),
        ("a/c no", 4), ("ifsc", 4), ("opening balance", 5), ("closing balance", 5),
        ("available balance", 4), ("debit", 3), ("credit", 3), ("transaction", 3),
        ("upi", 3), ("neft", 4), ("imps", 4), ("rtgs", 4), ("emi", 3),
        ("credit card", 4), ("minimum due", 4), ("statement period", 4),
        ("withdrawal", 3), ("deposit", 3), ("branch", 2), ("cheque", 3),
    ],
    "Insurance": [
        ("insurance", 4), ("policy number", 5), ("policy no", 5), ("insurer", 4),
        ("sum assured", 5), ("premium", 4), ("nominee", 4), ("claim", 3),
        ("policyholder", 4), ("coverage", 3), ("deductible", 4), ("maturity", 3),
        ("renewal", 3), ("waiting period", 4), ("exclusion", 3), ("cashless", 4),
        ("tpa", 3), ("health policy", 5), ("life cover", 4), ("endorsement", 3),
    ],
    "Education": [
        ("university", 3), ("college", 3), ("semester", 4), ("marksheet", 5),
        ("mark sheet", 5), ("cgpa", 5), ("sgpa", 5), ("transcript", 4),
        ("examination", 3), ("exam", 2), ("hall ticket", 4), ("admit card", 4),
        ("tuition fee", 4), ("admission", 3), ("bonafide", 4), ("syllabus", 4),
        ("student", 2), ("roll no", 4), ("register no", 4), ("degree", 3),
        ("grade", 3), ("credits", 3), ("scholarship", 3), ("assignment", 3),
    ],
    "Legal": [
        ("agreement", 4), ("contract", 4), ("court", 4), ("advocate", 4),
        ("legal notice", 5), ("plaintiff", 5), ("defendant", 5), ("clause", 3),
        ("affidavit", 5), ("arbitration", 4), ("jurisdiction", 4), ("statute", 4),
        ("hereby", 2), ("witnesseth", 5), ("indemnity", 4), ("termination", 3),
        ("breach", 4), ("summon", 4), ("petition", 4), ("stamp duty", 4),
        ("notary", 4), ("whereas", 3), ("party of the first part", 5),
    ],
    "Notices": [
        ("circular", 4), ("notice", 3), ("notification", 4), ("office order", 4),
        ("memo", 3), ("memorandum", 4), ("directive", 4), ("holiday", 3),
        ("are hereby informed", 4), ("administrative", 3), ("announcement", 3),
        ("schedule", 2), ("meeting", 2), ("deadline", 2), ("circular no", 4),
    ],
}


def _clean_lines(text: str) -> List[str]:
    return [
        line.strip()
        for line in text.splitlines()
        if line.strip() and not line.strip().startswith("---") and not line.strip().startswith("===")
    ]


def _extract_dates(text: str) -> List[str]:
    patterns = [
        r"\b\d{1,2}(?:st|nd|rd|th)?\s+(?:January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*,?\s+\d{2,4}\b",
        r"\b(?:January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+\d{1,2}(?:st|nd|rd|th)?,?\s+\d{2,4}\b",
        r"\b\d{4}-\d{1,2}-\d{1,2}\b",
        r"\b\d{1,2}[./-]\d{1,2}[./-]\d{2,4}\b",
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


def _extract_amounts(text: str) -> List[str]:
    pat = re.compile(r"(?:₹|Rs\.?|INR|USD|\$|EUR|€)\s*[\d,]+(?:\.\d{1,2})?", re.I)
    found: List[str] = []
    seen = set()
    for m in pat.finditer(text):
        val = m.group(0).strip()
        if val.lower() not in seen:
            seen.add(val.lower())
            found.append(val)
    return found[:12]


def _check_ocr_quality(text: str) -> Dict[str, Any]:
    cleaned = text.strip()
    if len(cleaned) < 40:
        return {
            "is_low_quality": True,
            "warning": "Very little text was extracted. The file may be blurry, handwritten, or scanned at low resolution.",
        }
    non_alpha = sum(1 for ch in cleaned if not ch.isalnum() and not ch.isspace() and ch not in ".,:-/()%₹$")
    ratio = non_alpha / max(1, len(cleaned))
    if ratio > 0.30:
        return {
            "is_low_quality": True,
            "warning": "Extracted text contains many unusual symbols, which may indicate noisy OCR results. Please verify key figures.",
        }
    return {"is_low_quality": False, "warning": ""}


def classify_document(payload: Dict[str, Any]) -> Dict[str, Any]:
    text = str(payload.get("document_text") or payload.get("raw_ocr_text") or "").strip()
    title = str(payload.get("document_title") or "").strip()
    combined = f"{title}\n{text}".lower()

    if not combined.strip():
        return {
            "success": True,
            "doc_type": "Notices",
            "confidence": 0.25,
            "needs_confirmation": True,
            "candidates": [{"doc_type": c, "confidence": 0.25} for c in CATEGORIES[:3]],
            "is_sensitive": False,
            "recommended_module": "notices_analyzer",
            "reason": "No text provided to classify.",
        }

    scores: Dict[str, float] = {}
    matched_terms: Dict[str, List[str]] = {}
    for cat, kw_list in CATEGORY_KEYWORDS.items():
        sc = 0.0
        hits: List[str] = []
        for kw, weight in kw_list:
            if kw in combined:
                sc += weight
                hits.append(kw)
        scores[cat] = sc
        matched_terms[cat] = hits

    total_score = sum(scores.values())
    ranked = sorted(scores.items(), key=lambda x: x[1], reverse=True)
    top_cat, top_score = ranked[0]
    second_score = ranked[1][1] if len(ranked) > 1 else 0.0

    if total_score <= 0:
        confidence = 0.35
        top_cat = "Notices"
    else:
        share = top_score / max(1.0, total_score)
        strength = min(1.0, top_score / 12.0)
        confidence = round(min(0.98, max(0.30, 0.45 * share + 0.55 * strength)), 3)

    margin = (top_score - second_score) / max(1.0, total_score) if total_score > 0 else 0.0
    needs_confirmation = confidence < 0.65 or (total_score > 0 and margin < 0.15)

    candidates = []
    for cat, sc in ranked[:3]:
        c_conf = round(min(0.98, sc / max(1.0, total_score)), 3) if total_score > 0 else 0.25
        candidates.append({"doc_type": cat, "confidence": c_conf})

    is_sensitive = top_cat in ("Medical", "Bank", "Insurance")
    return {
        "success": True,
        "doc_type": top_cat,
        "confidence": confidence,
        "needs_confirmation": needs_confirmation,
        "candidates": candidates,
        "matched_keywords": matched_terms.get(top_cat, [])[:6],
        "is_sensitive": is_sensitive,
        "recommended_module": f"{top_cat.lower()}_analyzer",
    }


def _extract_actions_generic(lines: List[str], dates: List[str], doc_type: str) -> List[Dict[str, str]]:
    verbs = (
        "submit", "pay", "upload", "register", "attend", "verify", "download",
        "consult", "follow", "renew", "retest", "repeat", "check", "review",
        "contact", "send", "complete", "sign", "file", "claim", "monitor",
    )
    actions: List[Dict[str, str]] = []
    seen = set()
    primary_date = dates[0] if dates else ""
    for line in lines:
        if len(actions) >= 5:
            break
        low = line.lower()
        if len(line) < 10 or len(line) > 240:
            continue
        if any(re.search(rf"\b{v}\b", low) for v in verbs) or any(
            k in low for k in ["elevated", "abnormal", "high", "due", "deadline", "expiry", "overdue", "recommended"]
        ):
            norm = low[:45]
            if norm in seen:
                continue
            seen.add(norm)
            line_date = next((d for d in dates if d.lower() in low), primary_date)
            priority = "High" if any(k in low for k in ["urgent", "elevated", "abnormal", "overdue", "penalty", "fine", "due"]) or not actions else "Medium"
            actions.append({
                "title": (line[:58] + "...") if len(line) > 58 else line,
                "description": line,
                "date_time": line_date,
                "priority": priority,
                "category": doc_type,
                "quote": line,
            })

    if not actions:
        defaults = {
            "Medical": "Share this report with your physician for clinical review",
            "Bank": "Verify all transactions and note upcoming payment due dates",
            "Insurance": "Review policy coverage, nominee, and renewal date",
            "Education": "Verify academic details and track upcoming deadlines",
            "Legal": "Review obligations and deadlines; consult legal counsel if needed",
            "Notices": "Review notice details and complete required steps before deadline",
        }
        actions.append({
            "title": defaults.get(doc_type, defaults["Notices"]),
            "description": defaults.get(doc_type, defaults["Notices"]),
            "date_time": primary_date,
            "priority": "Medium",
            "category": doc_type,
            "quote": lines[0] if lines else "",
        })
    return actions


def _analyze_medical(lines: List[str], text: str, dates: List[str]) -> Dict[str, Any]:
    lab_metrics: List[Dict[str, str]] = []
    abnormal_flags: List[str] = []
    metric_pat = re.compile(
        r"\b(hemoglobin|hb|glucose|fasting blood sugar|fbs|ppbs|hba1c|cholesterol|ldl|hdl|triglycerides|creatinine|tsh|wbc|rbc|platelets?|bp|blood pressure)\b[:\s-]*([\d./]+(?:\s*(?:mg/dl|g/dl|%|mmol/l|mmhg|u/l|cells/cumm))?)",
        re.I,
    )
    for line in lines:
        m = metric_pat.search(line)
        if m:
            status = "Flagged" if any(k in line.lower() for k in ["high", "low", "elevated", "abnormal", "critical", "borderline"]) else "Recorded"
            item = {"metric": m.group(1).strip(), "value": m.group(2).strip(), "status": status, "line": line}
            lab_metrics.append(item)
            if status == "Flagged":
                abnormal_flags.append(line)
        elif any(k in line.lower() for k in ["elevated", "abnormal", "above normal", "below normal", "positive", "deficiency"]):
            abnormal_flags.append(line)

    recommendations = [
        l for l in lines
        if any(k in l.lower() for k in ["recommend", "advis", "consult", "follow-up", "follow up", "medication", "repeat test", "diet"])
    ][:5]

    return {
        "module": "medical_analyzer",
        "privacy_notice": "Sensitive medical document — recommended to protect with Document PIN lock.",
        "lab_metrics": lab_metrics[:10],
        "abnormal_flags": abnormal_flags[:6],
        "recommendations": recommendations,
        "dates_found": dates[:5],
    }


def _analyze_bank(lines: List[str], text: str, dates: List[str]) -> Dict[str, Any]:
    amounts = _extract_amounts(text)
    balances = [
        l for l in lines
        if any(k in l.lower() for k in ["opening balance", "closing balance", "available balance", "total debit", "total credit", "minimum due", "total due"])
    ][:6]
    transactions = [
        l for l in lines
        if any(k in l.lower() for k in ["debit", "credit", "upi", "neft", "imps", "atm", "emi", "transfer", "withdrawal", "deposit"])
    ][:8]
    masked_acc = []
    for m in re.finditer(r"(?:account|a/c)\s*(?:no\.?|number)?[:\s-]*([xX*\d]{4,18})", text, re.I):
        raw_acc = m.group(1)
        masked = ("*" * max(0, len(raw_acc) - 4)) + raw_acc[-4:]
        masked_acc.append(masked)

    return {
        "module": "bank_analyzer",
        "privacy_notice": "Sensitive financial document — recommended to protect with Document PIN lock.",
        "masked_accounts": list(dict.fromkeys(masked_acc))[:3],
        "balance_summary": balances,
        "amounts_detected": amounts,
        "transaction_highlights": transactions,
        "dates_found": dates[:5],
    }


def _analyze_insurance(lines: List[str], text: str, dates: List[str]) -> Dict[str, Any]:
    amounts = _extract_amounts(text)
    policy_nums = re.findall(r"(?:policy\s*(?:no\.?|number)\s*[:#-]*\s*)([A-Z0-9/-]{5,25})", text, re.I)
    coverage_lines = [
        l for l in lines
        if any(k in l.lower() for k in ["sum assured", "coverage", "premium", "deductible", "nominee", "renewal", "expiry", "maturity", "claim"])
    ][:8]
    exclusions = [
        l for l in lines
        if any(k in l.lower() for k in ["exclusion", "waiting period", "not covered", "co-pay", "copay"])
    ][:5]

    return {
        "module": "insurance_analyzer",
        "policy_numbers": list(dict.fromkeys(policy_nums))[:3],
        "amounts_detected": amounts,
        "coverage_and_premium": coverage_lines,
        "exclusions_and_conditions": exclusions,
        "dates_found": dates[:5],
    }


def _analyze_education(lines: List[str], text: str, dates: List[str]) -> Dict[str, Any]:
    amounts = _extract_amounts(text)
    grades = [
        l for l in lines
        if any(k in l.lower() for k in ["cgpa", "sgpa", "gpa", "grade", "marks", "percentage", "result", "pass", "credits", "semester"])
    ][:8]
    reqs = [
        l for l in lines
        if any(k in l.lower() for k in ["certificate", "marksheet", "hall ticket", "admit card", "id card", "bonafide", "fee"])
    ][:6]

    return {
        "module": "education_analyzer",
        "academic_highlights": grades,
        "fees_detected": amounts,
        "required_documents_or_fees": reqs,
        "dates_found": dates[:5],
    }


def _analyze_legal(lines: List[str], text: str, dates: List[str]) -> Dict[str, Any]:
    amounts = _extract_amounts(text)
    obligations = [
        l for l in lines
        if any(k in l.lower() for k in ["shall", "must", "obligat", "agree", "undertake", "liable", "comply", "within"])
    ][:6]
    risks = [
        l for l in lines
        if any(k in l.lower() for k in ["penalty", "breach", "terminat", "damages", "default", "court", "legal action", "forfeit"])
    ][:6]

    return {
        "module": "legal_analyzer",
        "key_obligations": obligations,
        "risks_and_penalties": risks,
        "amounts_detected": amounts,
        "dates_found": dates[:5],
    }


def _analyze_notices(lines: List[str], text: str, dates: List[str]) -> Dict[str, Any]:
    amounts = _extract_amounts(text)
    key_lines = [
        l for l in lines
        if any(k in l.lower() for k in ["hereby", "inform", "submit", "pay", "attend", "deadline", "last date", "required", "schedule"])
    ][:6]
    return {
        "module": "notices_analyzer",
        "key_directives": key_lines or lines[:4],
        "amounts_detected": amounts,
        "dates_found": dates[:5],
    }


def analyze_document_by_type(payload: Dict[str, Any]) -> Dict[str, Any]:
    text = str(payload.get("document_text") or payload.get("raw_ocr_text") or "").strip()
    title_hint = str(payload.get("document_title") or "Uploaded Document").strip()
    explicit_type = str(payload.get("doc_type") or "").strip()

    classification = classify_document(payload)
    doc_type = explicit_type if explicit_type in CATEGORIES else classification["doc_type"]
    confidence = 1.0 if explicit_type in CATEGORIES else classification["confidence"]
    needs_confirmation = False if explicit_type in CATEGORIES else classification["needs_confirmation"]

    ocr_quality = _check_ocr_quality(text)
    lines = _clean_lines(text)
    dates = _extract_dates(text)
    primary_deadline = dates[0] if dates else ""

    if doc_type == "Medical":
        structured = _analyze_medical(lines, text, dates)
    elif doc_type == "Bank":
        structured = _analyze_bank(lines, text, dates)
    elif doc_type == "Insurance":
        structured = _analyze_insurance(lines, text, dates)
    elif doc_type == "Education":
        structured = _analyze_education(lines, text, dates)
    elif doc_type == "Legal":
        structured = _analyze_legal(lines, text, dates)
    else:
        structured = _analyze_notices(lines, text, dates)

    summary_lines = lines[:4]
    summary = (
        f"{doc_type} Document Summary ({title_hint}):\n" + "\n".join(f"• {l}" for l in summary_lines)
        if summary_lines
        else "No readable text could be extracted from this document."
    )
    if len(summary) > 780:
        summary = summary[:777].rstrip() + "..."

    actions = _extract_actions_generic(lines, dates, doc_type)
    evidence_snippets = [{"line_number": idx + 1, "quote": l} for idx, l in enumerate(lines[:5])]

    return {
        "success": True,
        "engine": "multi-doc-python-ai",
        "document_title": title_hint,
        "doc_type": doc_type,
        "confidence": confidence,
        "needs_confirmation": needs_confirmation,
        "candidates": classification["candidates"],
        "is_sensitive": doc_type in ("Medical", "Bank", "Insurance"),
        "primary_deadline": primary_deadline,
        "summary": summary,
        "structured_insights": structured,
        "actions": actions,
        "evidence_snippets": evidence_snippets,
        "ocr_quality": ocr_quality,
    }


def ask_document_with_evidence(payload: Dict[str, Any]) -> Dict[str, Any]:
    question = str(payload.get("question") or "").strip()
    text = str(payload.get("document_text") or payload.get("raw_ocr_text") or "").strip()
    if not question:
        return {"success": False, "message": "question is required"}
    if not text:
        return {
            "success": True,
            "answer": "No document text is available yet. Please upload or scan a readable document first.",
            "evidence": [],
            "confidence": "low",
            "is_missing_or_uncertain": True,
        }

    raw_lines = [l.strip() for l in text.splitlines() if l.strip()]
    stop = {
        "what", "when", "where", "which", "who", "why", "how", "this", "that", "the",
        "and", "for", "with", "from", "about", "does", "have", "your", "document", "is", "are", "in", "on", "to", "of",
    }
    tokens = [w for w in re.sub(r"[^a-z0-9\s]", " ", question.lower()).split() if len(w) >= 3 and w not in stop]

    scored: List[Tuple[int, str, int]] = []
    for idx, line in enumerate(raw_lines, start=1):
        low = line.lower()
        sc = 0
        for tok in tokens:
            if re.search(rf"\b{re.escape(tok)}\b", low):
                sc += 3
            elif tok in low:
                sc += 1
        if sc > 0:
            scored.append((idx, line, sc))

    scored.sort(key=lambda x: x[2], reverse=True)
    top = scored[:4]

    if not top:
        return {
            "success": True,
            "engine": "multi-doc-python-ai",
            "answer": "I could not find a clear answer to this question in the uploaded document. The information may be missing or unreadable from OCR.",
            "evidence": [],
            "confidence": "low",
            "is_missing_or_uncertain": True,
        }

    best_score = top[0][2]
    confidence = "high" if best_score >= 6 else "medium"
    evidence = [{"line_number": idx, "quote": line} for idx, line, _ in top]
    answer = "Based on the uploaded document:\n" + "\n".join(f"• {item['quote']}" for item in evidence[:3])

    return {
        "success": True,
        "engine": "multi-doc-python-ai",
        "answer": answer,
        "evidence": evidence,
        "confidence": confidence,
        "is_missing_or_uncertain": confidence == "low",
    }


def compare_documents(payload: Dict[str, Any]) -> Dict[str, Any]:
    doc_a = payload.get("doc_a") or {}
    doc_b = payload.get("doc_b") or {}
    title_a = str(doc_a.get("title") or "Document A")
    title_b = str(doc_b.get("title") or "Document B")
    text_a = str(doc_a.get("text") or "")
    text_b = str(doc_b.get("text") or "")

    lines_a = set(_clean_lines(text_a))
    lines_b = set(_clean_lines(text_b))
    dates_a = _extract_dates(text_a)
    dates_b = _extract_dates(text_b)
    amounts_a = _extract_amounts(text_a)
    amounts_b = _extract_amounts(text_b)

    only_in_a = [l for l in _clean_lines(text_a) if l not in lines_b][:6]
    only_in_b = [l for l in _clean_lines(text_b) if l not in lines_a][:6]
    common = [l for l in _clean_lines(text_a) if l in lines_b][:5]

    return {
        "success": True,
        "engine": "multi-doc-python-ai",
        "doc_a_title": title_a,
        "doc_b_title": title_b,
        "dates_a": dates_a[:5],
        "dates_b": dates_b[:5],
        "amounts_a": amounts_a[:6],
        "amounts_b": amounts_b[:6],
        "added_or_changed_in_b": only_in_b,
        "removed_or_only_in_a": only_in_a,
        "unchanged_highlights": common,
        "summary": f"Compared '{title_a}' and '{title_b}': found {len(only_in_b)} new/changed lines in '{title_b}' and {len(common)} matching lines.",
    }


def extract_ocr_from_file(payload: Dict[str, Any]) -> Dict[str, Any]:
    file_path = str(payload.get("file_path") or "").strip()
    if not file_path or not os.path.exists(file_path):
        return {"success": False, "extracted_text": "", "ocr_engine": "none", "message": "File not found"}

    ext = os.path.splitext(file_path)[1].lower()
    if ext in (".txt", ".md", ".csv", ".json"):
        try:
            with open(file_path, "r", encoding="utf-8", errors="ignore") as f:
                txt = f.read().strip()
            return {"success": True, "extracted_text": txt, "ocr_engine": "text-reader"}
        except Exception as exc:
            return {"success": False, "extracted_text": "", "ocr_engine": "text-reader", "message": str(exc)}

    if ext == ".pdf":
        for mod_name in ("pypdf", "PyPDF2"):
            try:
                mod = __import__(mod_name)
                reader = mod.PdfReader(file_path)
                pages = [p.extract_text() or "" for p in reader.pages[:15]]
                txt = "\n".join(p.strip() for p in pages if p.strip())
                if txt:
                    return {"success": True, "extracted_text": txt, "ocr_engine": mod_name}
            except Exception:
                pass
        try:
            import fitz  # PyMuPDF
            doc = fitz.open(file_path)
            pages = [page.get_text() for page in doc[:15]]
            txt = "\n".join(p.strip() for p in pages if p.strip())
            if txt:
                return {"success": True, "extracted_text": txt, "ocr_engine": "pymupdf"}
        except Exception:
            pass
        return {
            "success": True,
            "extracted_text": "",
            "ocr_engine": "client-mlkit-fallback",
            "message": "PDF uploaded; server PDF text library not installed, using client OCR text if provided.",
        }

    if ext in (".png", ".jpg", ".jpeg", ".webp", ".bmp"):
        try:
            import pytesseract
            from PIL import Image
            txt = pytesseract.image_to_string(Image.open(file_path)).strip()
            return {"success": True, "extracted_text": txt, "ocr_engine": "pytesseract"}
        except Exception:
            return {
                "success": True,
                "extracted_text": "",
                "ocr_engine": "client-mlkit-fallback",
                "message": "Image uploaded; server Tesseract not installed, using client ML Kit OCR text if provided.",
            }

    return {"success": True, "extracted_text": "", "ocr_engine": "unsupported-ext", "message": f"Unsupported extension {ext}"}
