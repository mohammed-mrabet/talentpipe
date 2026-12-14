"""Ranking quality on the fictitious labelled dataset: python -m matching.benchmark

For each offer, AUC = share of (relevant, irrelevant) CV pairs where the relevant
CV gets the higher score (1.0 = perfect ranking, 0.5 = random).
"""

from __future__ import annotations

import json
from pathlib import Path

from .scorer import score

DATASET = Path(__file__).resolve().parent.parent / "benchmark" / "dataset.json"


def evaluate(path: Path = DATASET) -> dict[str, dict[str, float]]:
    data = json.loads(path.read_text(encoding="utf-8"))
    report: dict[str, dict[str, float]] = {}
    for offer in data["offers"]:
        scored = [
            (score(cv["text"], offer["title"], offer["description"], offer["requirements"]).score, cv["labels"][offer["id"]])
            for cv in data["cvs"]
        ]
        pos = [s for s, label in scored if label == 1]
        neg = [s for s, label in scored if label == 0]
        pairs = [(p, n) for p in pos for n in neg]
        auc = sum(1.0 if p > n else 0.5 if p == n else 0.0 for p, n in pairs) / len(pairs)
        top = sorted(scored, key=lambda x: -x[0])[: len(pos)]
        report[offer["id"]] = {
            "auc": round(auc, 3),
            "precision_at_k": round(sum(label for _, label in top) / len(pos), 3),
            "min_relevant": min(pos),
            "max_irrelevant": max(neg),
        }
    return report


if __name__ == "__main__":
    results = evaluate()
    for offer, metrics in results.items():
        print(f"{offer:10} " + "  ".join(f"{k}={v}" for k, v in metrics.items()))
    print(f"mean AUC = {sum(m['auc'] for m in results.values()) / len(results):.3f}")
