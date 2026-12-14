"""Skill taxonomy: canonical name -> synonyms (normalised, without accents).

A small, readable dictionary on purpose: every match can be explained to a
recruiter ("Symfony found as 'symfony 7'"), unlike an opaque embedding.
"""

from __future__ import annotations

import re
from dataclasses import dataclass

from .text import normalize

SKILLS: dict[str, tuple[str, list[str]]] = {
    # canonical: (category, synonyms)
    "PHP": ("Langages", ["php", "php8", "php 8"]),
    "Java": ("Langages", ["java", "java 17", "java 21", "jdk"]),
    "Python": ("Langages", ["python", "python3"]),
    "JavaScript": ("Langages", ["javascript", "js", "ecmascript"]),
    "TypeScript": ("Langages", ["typescript", "ts"]),
    "C#": ("Langages", ["c#", "csharp", "c sharp"]),
    "C++": ("Langages", ["c++", "cpp"]),
    "Go": ("Langages", ["golang"]),
    "Kotlin": ("Langages", ["kotlin"]),
    "SQL": ("Données", ["sql", "requetes sql"]),
    "Symfony": ("Back-end", ["symfony", "symfony 6", "symfony 7"]),
    "Laravel": ("Back-end", ["laravel"]),
    "Doctrine": ("Back-end", ["doctrine", "doctrine orm"]),
    "API Platform": ("Back-end", ["api platform", "api-platform"]),
    "Spring Boot": ("Back-end", ["spring boot", "spring", "spring security"]),
    "NestJS": ("Back-end", ["nestjs", "nest.js", "nest js"]),
    "Node.js": ("Back-end", ["node.js", "nodejs", "node js", "node"]),
    "Express": ("Back-end", ["express", "express.js"]),
    "FastAPI": ("Back-end", ["fastapi"]),
    "Django": ("Back-end", ["django"]),
    ".NET": ("Back-end", [".net", "dotnet", "asp.net", "asp.net core"]),
    "Vue.js": ("Front-end", ["vue.js", "vuejs", "vue js", "vue 3", "vue"]),
    "React": ("Front-end", ["react", "react.js", "reactjs"]),
    "Next.js": ("Front-end", ["next.js", "nextjs", "next js"]),
    "Angular": ("Front-end", ["angular"]),
    "HTML/CSS": ("Front-end", ["html", "css", "html5", "css3", "sass", "scss"]),
    "Pinia": ("Front-end", ["pinia", "vuex"]),
    "PostgreSQL": ("Données", ["postgresql", "postgres", "psql"]),
    "MySQL": ("Données", ["mysql", "mariadb"]),
    "MongoDB": ("Données", ["mongodb", "mongo"]),
    "Redis": ("Données", ["redis"]),
    "Elasticsearch": ("Données", ["elasticsearch", "elastic", "opensearch"]),
    "Oracle": ("Données", ["oracle", "pl/sql", "plsql"]),
    "RabbitMQ": ("Architecture", ["rabbitmq", "amqp"]),
    "Kafka": ("Architecture", ["kafka", "apache kafka"]),
    "Microservices": ("Architecture", ["microservices", "microservice", "micro-services", "micro services"]),
    "REST": ("Architecture", ["rest", "api rest", "restful", "openapi", "swagger"]),
    "GraphQL": ("Architecture", ["graphql"]),
    "Docker": ("DevOps", ["docker", "dockerfile", "docker compose", "docker-compose", "conteneurs", "containers"]),
    "Kubernetes": ("DevOps", ["kubernetes", "k8s", "k3s", "helm", "kustomize"]),
    "Jenkins": ("DevOps", ["jenkins", "jenkinsfile"]),
    "GitHub Actions": ("DevOps", ["github actions"]),
    "GitLab CI": ("DevOps", ["gitlab ci", "gitlab-ci"]),
    "CI/CD": ("DevOps", ["ci/cd", "ci cd", "integration continue", "continuous integration", "deploiement continu"]),
    "Git": ("DevOps", ["git", "github", "gitlab"]),
    "Linux": ("DevOps", ["linux", "ubuntu", "debian", "bash", "shell"]),
    "Terraform": ("DevOps", ["terraform"]),
    "AWS": ("Cloud", ["aws", "amazon web services"]),
    "Azure": ("Cloud", ["azure"]),
    "GCP": ("Cloud", ["gcp", "google cloud"]),
    "Prometheus/Grafana": ("DevOps", ["prometheus", "grafana"]),
    "PHPUnit": ("Qualité", ["phpunit"]),
    "Jest": ("Qualité", ["jest"]),
    "JUnit": ("Qualité", ["junit"]),
    "Playwright/Cypress": ("Qualité", ["playwright", "cypress", "selenium"]),
    "Tests automatisés": ("Qualité", ["tests unitaires", "tests automatises", "unit tests", "tdd", "tests d integration"]),
    "PHPStan": ("Qualité", ["phpstan", "psalm"]),
    "SonarQube": ("Qualité", ["sonarqube", "sonar"]),
    "Sécurité applicative": ("Sécurité", ["owasp", "securite applicative", "application security", "appsec", "pentest"]),
    "OAuth2/JWT": ("Sécurité", ["oauth2", "oauth", "jwt", "openid connect", "oidc", "keycloak"]),
    "RGPD": ("Sécurité", ["rgpd", "gdpr"]),
    "Scrum/Agile": ("Méthodes", ["scrum", "agile", "kanban", "sprint"]),
    "Jira": ("Méthodes", ["jira"]),
    "Machine Learning": ("IA", ["machine learning", "apprentissage automatique", "scikit-learn", "sklearn"]),
    "LLM / IA générative": ("IA", ["llm", "ia generative", "generative ai", "langchain", "rag", "openai"]),
    "Anglais": ("Langues", ["anglais", "english"]),
}


@dataclass(frozen=True)
class Found:
    skill: str
    category: str
    evidence: str  # the synonym actually found in the text


_PATTERNS: list[tuple[str, str, str, re.Pattern[str]]] = []
# Canonical names too ambiguous to search on their own ("Go" is also an English word).
SYNONYMS_ONLY = {"Go"}

for canonical, (category, synonyms) in SKILLS.items():
    names = synonyms if canonical in SYNONYMS_ONLY else synonyms + [normalize(canonical)]
    for syn in sorted(set(names), key=len, reverse=True):
        # Whole-word match: "java" must not match "javascript", "go" not "google".
        pattern = re.compile(r"(?<![a-z0-9+#])" + re.escape(syn) + r"(?![a-z0-9+#])")
        _PATTERNS.append((canonical, category, syn, pattern))


def find_skills(text: str) -> dict[str, Found]:
    """Skills present in a text, with the matching expression as evidence."""
    norm = normalize(text)
    found: dict[str, Found] = {}
    for canonical, category, syn, pattern in _PATTERNS:
        if canonical not in found and pattern.search(norm):
            found[canonical] = Found(canonical, category, syn)
    return found
