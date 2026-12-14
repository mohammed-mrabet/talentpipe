<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Constraints as Assert;

final class PublicApplicationInput
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 120)]
    #[Assert\Regex(pattern: '/^[^<>{}\\\\]+$/u', message: 'The name contains forbidden characters.')]
    public string $fullName = '';

    #[Assert\NotBlank]
    #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 254)]
    public string $email = '';

    #[Assert\Regex(pattern: '/^\+?[0-9 .\-()]{6,30}$/', message: 'Invalid phone number.')]
    public ?string $phone = null;

    #[Assert\Length(max: 5000)]
    public ?string $coverLetter = null;

    /** GDPR: explicit, informed consent to process the application data. */
    #[Assert\IsTrue(message: 'You must accept the privacy notice.')]
    public bool $consent = false;

    #[Assert\NotNull(message: 'A CV in PDF format is required.')]
    #[Assert\File(maxSize: '5M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'The CV must be a PDF.')]
    public ?UploadedFile $cv = null;

    /** Honeypot: hidden in the form, real people leave it empty, bots fill it. */
    public string $website = '';

    public static function fromRequest(Request $request): self
    {
        $in = new self();
        $in->fullName = trim((string) $request->request->get('fullName', ''));
        $in->email = trim((string) $request->request->get('email', ''));
        $phone = trim((string) $request->request->get('phone', ''));
        $in->phone = '' === $phone ? null : $phone;
        $letter = trim((string) $request->request->get('coverLetter', ''));
        $in->coverLetter = '' === $letter ? null : $letter;
        $in->consent = \in_array($request->request->get('consent'), ['1', 'true', 'on'], true);
        $file = $request->files->get('cv');
        $in->cv = $file instanceof UploadedFile ? $file : null;
        $in->website = (string) $request->request->get('website', '');

        return $in;
    }
}
