#!/opt/venv/bin/python3
"""
python_scripts/extract_and_quiz.py
-------------------------------------------------------------------------
AI Quiz Generation.

Invoked by PHP as:
    python3 extract_and_quiz.py /absolute/path/to/document.pdf

Pipeline:
    1. Extract raw text from the PDF using pdfplumber.
    2. Run the text through spaCy (en_core_web_sm) to identify nouns/proper
       nouns weighted by frequency (a lightweight stand-in for full TF-IDF
       keyword extraction, fast enough to run per-request).
    3. For each candidate keyword's "home" sentence, mask the keyword with
       underscores to build a fill-in-the-blank question.
    4. Print a single JSON object to stdout. ALL output to stdout must be
       valid JSON and nothing else — PHP's bridge parses stdout directly.
    5. Any error must be reported as {"error": "..."} on stdout (not stderr)
       so PHP can surface a clean message; stderr is reserved for unexpected
       crashes/tracebacks that PHP logs but does not show to the user.
-------------------------------------------------------------------------
"""

import sys
import json
import re
from collections import Counter

# Defer heavy imports until after basic arg validation, so a bad invocation
# fails fast without paying the spaCy/pdfplumber import cost.


def emit(payload: dict) -> None:
    """Print exactly one JSON object to stdout and exit cleanly."""
    sys.stdout.write(json.dumps(payload, ensure_ascii=False))
    sys.stdout.flush()


def emit_error(message: str) -> None:
    emit({"error": message})
    sys.exit(0)  # exit 0 so PHP doesn't treat a *handled* error as a crash


def main() -> None:
    if len(sys.argv) < 2:
        emit_error("Missing required argument: document file path.")
        return

    file_path = sys.argv[1]

    import os
    if not os.path.isfile(file_path):
        emit_error(f"File not found at path: {file_path}")
        return

    # -------------------------------------------------------------------
    # 1. Extract text with pdfplumber
    # -------------------------------------------------------------------
    try:
        import pdfplumber
    except ImportError:
        emit_error("Server is missing the pdfplumber dependency.")
        return

    full_text_parts = []
    try:
        with pdfplumber.open(file_path) as pdf:
            for page in pdf.pages:
                page_text = page.extract_text()
                if page_text:
                    full_text_parts.append(page_text)
    except Exception as exc:  # noqa: BLE001 - we deliberately catch broadly here
        emit_error(f"Failed to read PDF: {exc}")
        return

    full_text = "\n".join(full_text_parts).strip()

    if not full_text:
        emit_error("Document appears to be unreadable or image-only (no extractable text layer). "
                   "Consider running OCR before uploading.")
        return

    # -------------------------------------------------------------------
    # 2. Load spaCy and process the text
    # -------------------------------------------------------------------
    try:
        import spacy
    except ImportError:
        emit_error("Server is missing the spaCy dependency.")
        return

    try:
        nlp = spacy.load("en_core_web_sm")
    except OSError:
        emit_error("spaCy model 'en_core_web_sm' is not installed on the server.")
        return

    # spaCy has a default max document length; guard very large PDFs.
    MAX_CHARS = 900_000
    if len(full_text) > MAX_CHARS:
        full_text = full_text[:MAX_CHARS]

    doc = nlp(full_text)

    # -------------------------------------------------------------------
    # 3. Identify candidate keywords: nouns/proper nouns, excluding
    #    stopwords and punctuation, ranked by frequency ("density weight").
    # -------------------------------------------------------------------
    candidate_tokens = [
        token.text for token in doc
        if token.pos_ in ("NOUN", "PROPN")
        and not token.is_stop
        and not token.is_punct
        and len(token.text) > 3  # skip very short/noisy tokens
        and token.text.isalpha()
    ]

    if not candidate_tokens:
        emit_error("No suitable keywords could be extracted from this document's content.")
        return

    frequency = Counter(t.lower() for t in candidate_tokens)
    # Keep original-case version for display, mapped from lowercase key.
    display_form = {}
    for t in candidate_tokens:
        display_form.setdefault(t.lower(), t)

    top_keywords = [kw for kw, _ in frequency.most_common(15)]

    # -------------------------------------------------------------------
    # 4. For each top keyword, find one sentence containing it and mask it.
    # -------------------------------------------------------------------
    sentences = [sent.text.strip() for sent in doc.sents if sent.text.strip()]

    questions = []
    used_sentences = set()

    for keyword in top_keywords:
        original_form = display_form[keyword]
        for sentence in sentences:
            if sentence in used_sentences:
                continue
            # Word-boundary, case-insensitive match of the keyword in this sentence.
            pattern = re.compile(r"\b" + re.escape(original_form) + r"\b", re.IGNORECASE)
            if pattern.search(sentence):
                blanked = pattern.sub("_______", sentence, count=1)
                questions.append({
                    "masked_sentence": blanked,
                    "answer": original_form,
                })
                used_sentences.add(sentence)
                break

        if len(questions) >= 10:  # cap quiz length at 10 questions
            break

    if not questions:
        emit_error("Could not construct fill-in-the-blank questions from the extracted text.")
        return

    emit({
        "questions": questions,
        "source_char_count": len(full_text),
    })


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:  # noqa: BLE001
        # Last-resort safety net: an unexpected crash still produces valid
        # JSON on stdout (PHP's bridge requires parseable stdout), while the
        # real traceback goes to stderr for server-side debugging.
        print(str(exc), file=sys.stderr)
        emit_error("An unexpected error occurred while processing the document.")
