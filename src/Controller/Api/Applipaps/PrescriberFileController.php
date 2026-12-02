<?php

namespace App\Controller\Api\Applipaps;

use App\Entity\Admin\Employed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Fichiers du profil prescripteur (pièce d'identité, avatar) envoyés par AppliPAPs.
 * Serveur à serveur : compte technique ROLE_API, JWT vérifié par le firewall "api".
 */
#[Route('/api/applipaps/prescripteur/{id}/{type}', requirements: ['id' => '\d+', 'type' => 'ci|avatar'])]
#[IsGranted('ROLE_API')]
final class PrescriberFileController extends AbstractController
{
    private const MAX_SIZE = 10 * 1024 * 1024;               // comme le formulaire AppliPAPs (10000k)
    private const MIME_TYPES = ['image/png', 'image/jpeg'];  // idem

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/employed/')] private string $avatarDirectory,
        // Pièces d'identité HORS de public/ : jamais servies par le serveur web
        #[Autowire('%kernel.project_dir%/var/storage/prescriber/')] private string $ciDirectory,
    ) {}

    #[Route('', name: 'api_applipaps_prescriber_file_upload', methods: ['POST'])]
    public function upload(Employed $employed, string $type, Request $request): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->json(['error' => 'Fichier manquant ou invalide.'], 400);
        }
        if ($file->getSize() > self::MAX_SIZE || !in_array($file->getMimeType(), self::MIME_TYPES, true)) {
            return $this->json(['error' => 'Type ou taille de fichier non autorisé.'], 422);
        }

        $filename = $this->expectedFilename($employed, $type);
        if (null === $filename) {
            return $this->json(['error' => 'Aucun fichier attendu pour ce profil.'], 409);
        }

        $file->move($this->directory($employed, $type), $filename);

        return $this->json(['message' => 'Fichier enregistré.']);
    }

    #[Route('', name: 'api_applipaps_prescriber_file_delete', methods: ['DELETE'])]
    public function delete(Employed $employed, string $type): JsonResponse
    {
        $filename = $this->expectedFilename($employed, $type);
        if (null !== $filename) {
            $path = $this->directory($employed, $type).'/'.$filename;
            if (is_file($path)) {
                unlink($path);
            }
        }

        return $this->json(['message' => 'Fichier supprimé.']);
    }

    /**
     * Nom enregistré en base par AppliPAPs ("ci-{slug}.jpg", "avatar-{slug}.png"...).
     * On n'accepte que ce format : aucun chemin ni "../" possible.
     */
    private function expectedFilename(Employed $employed, string $type): ?string
    {
        if (!in_array('ROLE_PRESCRIBER', $employed->getRoles(), true)) {
            return null;
        }
        $name = 'ci' === $type ? $employed->getCiFileName() : $employed->getAvatarName();

        return $name && preg_match('/^'.$type.'-[A-Za-z0-9_-]+\.(jpe?g|png|pdf)$/', $name) ? $name : null;
    }

    private function directory(Employed $employed, string $type): string
    {
        $base = 'ci' === $type ? $this->ciDirectory : $this->avatarDirectory;

        return rtrim($base, '/').'/'.$employed->getSlug();
    }
}
