// TalentPipe CI/CD pipeline (declarative).
// Needs a Jenkins agent with Docker (see jenkins/README.md to run Jenkins locally).
pipeline {
  agent any

  options {
    timestamps()
    timeout(time: 45, unit: 'MINUTES')
    disableConcurrentBuilds(abortPrevious: true)
    buildDiscarder(logRotator(numToKeepStr: '20'))
  }

  environment {
    REGISTRY   = "${env.DOCKER_REGISTRY ?: 'localhost:5000'}"
    IMAGE_TAG  = "${env.GIT_COMMIT?.take(12) ?: 'dev'}"
    NODE_IMAGE = 'node:22-alpine'
    PHP_IMAGE  = 'composer:2'
  }

  stages {
    stage('Secrets scan') {
      // Fails the build if a key, password or token was committed.
      steps {
        sh 'docker run --rm -v "$PWD:/repo" zricethezav/gitleaks:v8.21.2 detect --source /repo --no-banner --redact'
      }
    }

    stage('Build & test') {
      parallel {
        stage('Gateway (NestJS)') {
          agent { docker { image "${NODE_IMAGE}"; reuseNode true } }
          steps {
            dir('services/gateway') {
              sh 'npm ci'
              sh 'npm run lint'
              sh 'npm run test:cov -- --ci --reporters=default --reporters=jest-junit'
              sh 'npm audit --omit=dev --audit-level=high'
            }
          }
          post { always { junit allowEmptyResults: true, testResults: 'services/gateway/junit.xml' } }
        }
        stage('Notifications (NestJS)') {
          agent { docker { image "${NODE_IMAGE}"; reuseNode true } }
          steps {
            dir('services/notifications') {
              sh 'npm ci'
              sh 'npm run lint'
              sh 'npm run test:cov -- --ci --reporters=default --reporters=jest-junit'
              sh 'npm audit --omit=dev --audit-level=high'
            }
          }
          post { always { junit allowEmptyResults: true, testResults: 'services/notifications/junit.xml' } }
        }
        stage('Core API (Symfony)') {
          agent { docker { image "${PHP_IMAGE}"; reuseNode true } }
          steps {
            dir('services/core-api') {
              sh 'composer install --no-interaction --prefer-dist --ignore-platform-req=ext-sockets'
              sh 'composer audit'
              sh 'composer install -d tools/phpstan --no-interaction'
              sh 'php bin/console cache:warmup --env=dev'
              sh 'tools/phpstan/vendor/bin/phpstan analyse --no-progress'
              sh 'php bin/phpunit --log-junit phpunit.xml'
            }
          }
          post { always { junit allowEmptyResults: true, testResults: 'services/core-api/phpunit.xml' } }
        }
        stage('Back-office (Vue.js)') {
          agent { docker { image "${NODE_IMAGE}"; reuseNode true } }
          steps {
            dir('apps/backoffice') {
              sh 'npm ci'
              sh 'npm test'
              sh 'npm run build'
            }
          }
        }
        stage('Careers (Next.js)') {
          agent { docker { image "${NODE_IMAGE}"; reuseNode true } }
          steps {
            dir('apps/careers') {
              sh 'npm ci'
              sh 'npm test'
              sh 'NEXT_TELEMETRY_DISABLED=1 npm run build'
            }
          }
        }
      }
    }

    stage('Docker images') {
      steps {
        sh 'docker compose build --pull'
      }
    }

    stage('Image scan') {
      // Known vulnerabilities in OS packages and dependencies of every image.
      steps {
        sh '''
          for image in $(docker compose config --images | sort -u | grep '^talentpipe-'); do
            docker run --rm -v /var/run/docker.sock:/var/run/docker.sock aquasec/trivy:0.57.1 \
              image --quiet --exit-code 1 --severity CRITICAL --ignore-unfixed "$image"
          done
        '''
      }
    }

    stage('End-to-end') {
      // The real stack: Postgres, RabbitMQ, all services, then a full recruiting scenario.
      steps {
        sh 'bash ./scripts/generate-secrets.sh'
        sh 'docker compose up -d --wait'
        sh '''
          docker run --rm --network talentpipe_edge -v "$PWD/e2e:/e2e" -w /e2e \
            -e GATEWAY_URL=http://gateway:3000 -e NOTIFICATIONS_URL=http://notifications:3002 \
            -e CORE_API_URL=http://core-api:8000 -e EXPECT_CORE_UNREACHABLE=1 \
            -e MAILPIT_URL=http://mailpit:8025 \
            -e ADMIN_EMAIL="$(grep ^SEED_ADMIN_EMAIL .env | cut -d= -f2)" \
            -e ADMIN_PASSWORD="$(grep ^SEED_ADMIN_PASSWORD .env | cut -d= -f2)" \
            ${NODE_IMAGE} sh -c 'npm ci && node smoke.mjs'
        '''
      }
      post {
        always {
          sh 'docker compose logs --no-color > compose.log || true'
          archiveArtifacts artifacts: 'compose.log', allowEmptyArchive: true
          sh 'docker compose down -v --remove-orphans || true'
          sh 'rm -f .env'
        }
      }
    }

    stage('Publish') {
      when { branch 'main' }
      steps {
        withCredentials([usernamePassword(credentialsId: 'docker-registry', usernameVariable: 'REG_USER', passwordVariable: 'REG_PASS')]) {
          sh 'echo "$REG_PASS" | docker login "$REGISTRY" -u "$REG_USER" --password-stdin'
          sh '''
            for svc in gateway notifications core-api backoffice careers; do
              docker tag "talentpipe-$svc" "$REGISTRY/talentpipe/$svc:$IMAGE_TAG"
              docker push "$REGISTRY/talentpipe/$svc:$IMAGE_TAG"
            done
          '''
        }
      }
    }
  }

  post {
    always { cleanWs(deleteDirs: true, notFailBuild: true) }
  }
}
