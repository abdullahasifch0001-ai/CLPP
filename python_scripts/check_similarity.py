#!/opt/venv/bin/python3
"""
python_scripts/check_similarity.py
-------------------------------------------------------------------------
Conceptual Grading & Plagiarism Engine.

Invoked by PHP as:
    python3 check_similarity.py "<submission text>" "<answer key text>"

Both text bodies arrive as CLI arguments (sys.argv[1], sys.argv[2]).
Output: a single JSON object on stdout, e.g.
    {"similarity_percentage": 78.42}
or, on a handled error:
    {"error": "..."}
-------------------------------------------------------------------------
"""

import sys
import json


def emit(payload: dict) -> None:
    sys.stdout.write(json.dumps(payload, ensure_ascii=False))
    sys.stdout.flush()


def emit_error(message: str) -> None:
    emit({"error": message})
    sys.exit(0)


def main() -> None:
    if len(sys.argv) < 3:
        emit_error("Both submission_text and answer_key_text arguments are required.")
        return

    submission_text = sys.argv[1].strip()
    answer_key_text = sys.argv[2].strip()

    if not submission_text or not answer_key_text:
        emit_error("Submission text and answer key text must not be empty.")
        return

    try:
        from sklearn.feature_extraction.text import TfidfVectorizer
        from sklearn.metrics.pairwise import cosine_similarity
    except ImportError:
        emit_error("Server is missing the scikit-learn dependency.")
        return

    try:
        # -----------------------------------------------------------------
        # Map both texts into the same TF-IDF vector space. stop_words=
        # 'english' reduces noise from common filler words so the
        # similarity score reflects conceptual/content overlap rather than
        # shared grammar.
        # -----------------------------------------------------------------
        vectorizer = TfidfVectorizer(stop_words="english")
        tfidf_matrix = vectorizer.fit_transform([submission_text, answer_key_text])

        # cosine_similarity returns a 2x2 matrix; [0][1] is the similarity
        # between document 0 (submission) and document 1 (answer key).
        similarity_score = cosine_similarity(tfidf_matrix[0:1], tfidf_matrix[1:2])[0][0]

        similarity_percentage = round(float(similarity_score) * 100, 2)

        emit({"similarity_percentage": similarity_percentage})

    except ValueError as exc:
        # TfidfVectorizer raises ValueError if, after removing stopwords,
        # the vocabulary is empty (e.g. both texts were ONLY stopwords/symbols).
        emit_error(f"Unable to compute similarity: {exc}")
    except Exception as exc:  # noqa: BLE001
        print(str(exc), file=sys.stderr)
        emit_error("An unexpected error occurred while computing similarity.")


if __name__ == "__main__":
    main()
