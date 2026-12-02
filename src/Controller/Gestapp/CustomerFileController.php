<?php

namespace App\Controller\Gestapp;

use App\Entity\Gestapp\Customer;
use App\Security\Voter\CustomerDocumentVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Téléchargement contrôlé des documents client (stockés hors de public/).
 * Sous ^/gestapp/customer : access_control exige déjà ROLE_EMPLOYED.
 */
final class CustomerFileController extends AbstractController
{
    public function __construct(
        #[Autowire('%customer_ci_directory%')] private string $storageDirectory,
    ) {}

    #[Route('/gestapp/customer/{id}/fichier/{type}', name: 'op_gestapp_customer_file',
        requirements: ['id' => '\d+', 'type' => 'ci|kbis'], methods: ['GET'])]
    public function download(Customer $customer, string $type): BinaryFileResponse
    {
        $this->denyAccessUnlessGranted(CustomerDocumentVoter::VIEW, $customer);

        $filename = 'ci' === $type ? $customer->getCifilename() : $customer->getKbisfilename();
        // Nom enregistré en base : un simple nom de fichier, jamais un chemin
        if (!$filename || basename($filename) !== $filename || str_starts_with($filename, '.')) {
            throw $this->createNotFoundException();
        }

        foreach ($this->candidateDirectories($customer) as $dir) {
            $path = rtrim($this->storageDirectory, '/').'/'.$dir.'/'.$filename;
            if (is_file($path)) {
                $response = new BinaryFileResponse($path);
                $response->setPrivate();
                $response->headers->addCacheControlDirective('no-store');
                $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename);

                return $response;
            }
        }

        throw $this->createNotFoundException();
    }

    /**
     * Les 3 conventions de nommage existantes (fiche client, fiche pro, dépôt depuis une transaction).
     *
     * @return string[]
     */
    private function candidateDirectories(Customer $customer): array
    {
        $dirs = [
            $customer->getSlug().'_'.$customer->getId(),
            $customer->getSlugStructure().'_'.$customer->getId(),
            $customer->getLastName().'_'.$customer->getFirstName(),
        ];

        // Les valeurs viennent de la base : on écarte tout ce qui ressemble à un chemin
        return array_unique(array_filter($dirs,
            static fn (string $d) => '' !== trim($d, '_') && !str_contains($d, '/') && !str_contains($d, '..')));
    }
}
