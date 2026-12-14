<?php

declare(strict_types=1);

namespace App\Http;

use App\Entity\Application;
use App\Entity\Interview;
use App\Entity\JobOffer;
use App\Entity\StageTransition;

/**
 * Explicit output shapes. Entities are never serialized wholesale, so adding a
 * column can never leak it to clients by accident.
 */
final class Presenter
{
    /** @return array<string, mixed> */
    public static function publicJob(JobOffer $j, bool $withDetails = false): array
    {
        $data = [
            'id' => $j->getId()->toRfc4122(),
            'slug' => $j->getSlug(),
            'title' => $j->getTitle(),
            'department' => $j->getDepartment(),
            'location' => $j->getLocation(),
            'contractType' => $j->getContractType()->value,
            'workMode' => $j->getWorkMode()->value,
            'publishedAt' => $j->getPublishedAt()?->format(\DATE_ATOM),
        ];
        if ($withDetails) {
            $data['description'] = $j->getDescription();
            $data['requirements'] = $j->getRequirements();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function staffJob(JobOffer $j): array
    {
        return self::publicJob($j, true) + [
            'status' => $j->getStatus()->value,
            'hiringManagerId' => $j->getHiringManagerId(),
            'createdBy' => $j->getCreatedBy(),
            'createdAt' => $j->getCreatedAt()->format(\DATE_ATOM),
            'updatedAt' => $j->getUpdatedAt()->format(\DATE_ATOM),
        ];
    }

    /**
     * @param list<string> $allowedTransitions
     *
     * @return array<string, mixed>
     */
    public static function application(Application $a, array $allowedTransitions = [], bool $withDetails = false): array
    {
        $c = $a->getCandidate();
        $data = [
            'id' => $a->getId()->toRfc4122(),
            'reference' => $a->getReference(),
            'stage' => $a->getStage(),
            'version' => $a->getVersion(),
            'rating' => $a->getRating(),
            'submittedAt' => $a->getSubmittedAt()->format(\DATE_ATOM),
            'updatedAt' => $a->getUpdatedAt()->format(\DATE_ATOM),
            'job' => ['id' => $a->getJob()->getId()->toRfc4122(), 'title' => $a->getJob()->getTitle()],
            'candidate' => ['id' => $c->getId()->toRfc4122(), 'fullName' => $c->getFullName()],
            'hasCv' => null !== $a->getCv(),
            'match' => null === $a->getMatchScore() ? null : [
                'score' => $a->getMatchScore(),
                'matchedAt' => $a->getMatchedAt()?->format(\DATE_ATOM),
            ] + ($a->getMatchDetails() ?? []),
            'allowedTransitions' => $allowedTransitions,
        ];
        if ($withDetails) {
            $data['candidate']['email'] = $c->getEmail();
            $data['candidate']['phone'] = $c->getPhone();
            $data['coverLetter'] = $a->getCoverLetter();
            $data['cv'] = null === $a->getCv() ? null : [
                'fileName' => $a->getCv()->originalName,
                'size' => $a->getCv()->size,
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function transition(StageTransition $t): array
    {
        return [
            'transition' => $t->getTransition(),
            'from' => $t->getFromStage(),
            'to' => $t->getToStage(),
            'actorId' => $t->getActorId(),
            'reason' => $t->getReason(),
            'occurredAt' => $t->getOccurredAt()->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    public static function interview(Interview $i): array
    {
        return [
            'id' => $i->getId()->toRfc4122(),
            'applicationId' => $i->getApplication()->getId()->toRfc4122(),
            'scheduledAt' => $i->getScheduledAt()->format(\DATE_ATOM),
            'durationMinutes' => $i->getDurationMinutes(),
            'location' => $i->getLocation(),
            'interviewerId' => $i->getInterviewerId(),
            'score' => $i->getScore(),
            'feedback' => $i->getFeedback(),
        ];
    }
}
