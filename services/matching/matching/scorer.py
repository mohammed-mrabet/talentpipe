"""Explainable CV / offer scoring.

score = 75 % skill coverage + 25 % vocabulary similarity

- Skill coverage: share of the offer's skills present in the CV. Skills named
  in the "profile wanted" section weigh twice those only mentioned in the
  description.
- Vocabulary similarity: cosine similarity of term frequencies (stop words
  removed), which rewards CVs that speak the offer's language beyond the
  taxonomy.

The result is an aid for the recruiter, never a decision (GDPR art. 22): the
service only annotates the application; people move candidates.
"""

from __future__ import annotations

import math
from collections import Counter
from dataclasses import dataclass, field

from . import MODEL_VERSION
from .skills import find_skills
from .text import tokens

SKILL_WEIGHT = 0.75
TEXT_WEIGHT = 0.25


@dataclass
class MatchResult:
    score: int  # 0..100
    matched_skills: list[str]
    missing_skills: list[str]
    extra_skills: list[str]
    summary: str
    model_version: str = MODEL_VERSION
    details: dict[str, float] = field(default_factory=dict)

    def to_payload(self) -> dict[str, object]:
        return {
            "score": self.score,
            "matchedSkills": self.matched_skills,
            "missingSkills": self.missing_skills,
            "extraSkills": self.extra_skills[:10],
            "summary": self.summary,
            "modelVersion": self.model_version,
        }


def cosine(a: Counter[str], b: Counter[str]) -> float:
    common = set(a) & set(b)
    num = sum(a[t] * b[t] for t in common)
    den = math.sqrt(sum(v * v for v in a.values())) * math.sqrt(sum(v * v for v in b.values()))
    return num / den if den else 0.0


def score(cv_text: str, job_title: str, job_description: str, job_requirements: str) -> MatchResult:
    required = find_skills(job_title + " " + job_requirements)
    mentioned = {k: v for k, v in find_skills(job_description).items() if k not in required}
    in_cv = find_skills(cv_text)

    weights = {s: 2.0 for s in required} | {s: 1.0 for s in mentioned}
    total = sum(weights.values())
    covered = sum(w for s, w in weights.items() if s in in_cv)
    coverage = covered / total if total else 0.0

    offer_terms = Counter(tokens(f"{job_title} {job_description} {job_requirements}"))
    cv_terms = Counter(tokens(cv_text))
    similarity = cosine(offer_terms, cv_terms)

    raw = SKILL_WEIGHT * coverage + TEXT_WEIGHT * min(1.0, similarity * 2)
    final = round(100 * raw)

    order = sorted(weights, key=lambda s: (-weights[s], s))
    matched = [s for s in order if s in in_cv]
    missing = [s for s in order if s not in in_cv]
    extra = sorted(s for s in in_cv if s not in weights)

    if not weights:
        summary = "L'offre ne cite aucune compétence reconnue : score fondé sur le vocabulaire uniquement."
    else:
        must = [s for s in missing if weights[s] == 2.0]
        summary = f"{len(matched)}/{len(weights)} compétences de l'offre trouvées dans le CV"
        summary += f" ; manquantes parmi les exigées : {', '.join(must[:5])}." if must else " ; toutes les compétences exigées sont présentes."

    return MatchResult(
        score=max(0, min(100, final)),
        matched_skills=matched,
        missing_skills=missing,
        extra_skills=extra,
        summary=summary,
        details={"coverage": round(coverage, 3), "similarity": round(similarity, 3)},
    )
