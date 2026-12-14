from matching.scorer import score
from matching.skills import find_skills
from matching.text import normalize


def test_whole_words_only():
    found = find_skills("Expert JavaScript, Google Analytics, ergonomie")
    assert "JavaScript" in found
    assert "Java" not in found  # "java" inside "javascript"
    assert "Go" not in found  # "go" inside "google"


def test_synonyms_accents_and_case():
    found = find_skills("Déploiement sur K8S, intégration continue avec Jenkins, NODE.JS et Vue 3")
    assert {"Kubernetes", "CI/CD", "Jenkins", "Node.js", "Vue.js"} <= set(found)
    assert found["Kubernetes"].evidence == "k8s"
    assert normalize("Éléments  Clés") == "elements cles"


def test_score_rewards_required_skills_and_explains():
    job = ("Développeur Symfony", "Microservices avec RabbitMQ et Docker.", "PHP, Symfony, PostgreSQL, Kubernetes")
    strong = score("PHP 8, Symfony 7, PostgreSQL, Kubernetes, Docker, RabbitMQ, microservices", *job)
    weak = score("Graphiste, Photoshop, Illustrator, mise en page", *job)
    assert strong.score >= 80
    assert weak.score <= 15
    assert strong.missing_skills == []
    assert weak.missing_skills[:4] == ["Kubernetes", "PHP", "PostgreSQL", "Symfony"]  # required first
    assert "Kubernetes" in weak.summary


def test_required_skills_weigh_more_than_mentioned_ones():
    job = ("Dev", "Environnement Docker.", "Symfony")
    with_required = score("Symfony", *job)
    with_mentioned = score("Docker", *job)
    assert with_required.score > with_mentioned.score


def test_bounds_and_offer_without_known_skills():
    r = score("", "Poste polyvalent", "Accueil et organisation", "Rigueur")
    assert 0 <= r.score <= 100
    assert "aucune compétence reconnue" in r.summary
    assert r.to_payload()["modelVersion"] == "skills-tf-1.0"
