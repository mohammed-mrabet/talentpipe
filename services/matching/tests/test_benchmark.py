from matching.benchmark import evaluate
from matching.scorer import score


def test_ranking_quality_on_the_labelled_dataset():
    report = evaluate()
    assert min(m["auc"] for m in report.values()) >= 0.9
    assert sum(m["precision_at_k"] for m in report.values()) / len(report) >= 0.75


def test_the_candidate_name_does_not_change_the_score():
    job = ("Développeur Symfony", "API REST", "PHP, Symfony, PostgreSQL")
    cv = "{name}\nDéveloppeur PHP Symfony, PostgreSQL, Docker, Git"
    scores = {score(cv.format(name=n), *job).score for n in ["Camille Martin", "Mohamed Benali", "Nguyen Thi Lan", "Jean-Pierre Dupont"]}
    assert len(scores) == 1, scores
