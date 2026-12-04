<?php

namespace App\Controller\Admin;

use App\Entity\Gestapp\Property;
use App\Repository\Gestapp\CustomerRepository;
use App\Repository\Gestapp\PropertyRepository;
use App\Service\CustomerDocumentDirectories;
use App\Service\PropertyDocumentDirectories;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Onglets « Documents » et « Clients » de la page Paramètres : vue d'ensemble des fichiers stockés.
 * Les documents sont hors de public/ (private/) : ils sont servis par des routes contrôlées, jamais par asset().
 */
#[Route('/gestapp/downloaddocument')]
#[IsGranted('ROLE_ADMIN')]   // liste TOUS les documents clients : admin uniquement
class DownloadDocumentController extends AbstractController
{
    public function __construct(
        #[Autowire('%property_doc_directory%')] private string $docDirectory,
        #[Autowire('%property_photo_directory%')] private string $photoDirectory,
        #[Autowire('%customer_ci_directory%')] private string $customerDirectory,
        private PropertyDocumentDirectories $propertyDirectories,
        private CustomerDocumentDirectories $customerDirectories,
    ) {}

    #[Route('/docs', name: 'app_admin_download_document_docs')]
    public function transaction(PropertyRepository $propertyRepository): Response
    {
        // Dossier → bien, selon les conventions de nommage connues (plus de découpage du nom de dossier)
        $owners = [];
        foreach ($propertyRepository->findAll() as $property) {
            $dirs = $this->propertyDirectories->candidates($property);
            foreach ($property->getAvenants() as $avenant) {
                $dirs = array_merge($dirs, $this->propertyDirectories->candidates($property, $avenant->getPathDir()));
            }
            foreach ($dirs as $dir) {
                $owners[$dir] ??= $property;
            }
        }

        // Dossiers présents : documents (private/) et photos (public/)
        $dirs = array_unique(array_merge(
            $this->subDirectories($this->docDirectory),
            $this->subDirectories($this->photoDirectory),
        ));

        $contents = [];
        foreach ($dirs as $dir) {
            $property = $owners[$dir] ?? null;
            $contents[] = [
                'dir' => $dir,
                'mandat' => $property instanceof Property ? $property->getRefMandat().$property->getDupMandat() : null,
                'refMandat' => $property?->getRefMandat(),
                'documents' => $this->files(rtrim($this->docDirectory, '/').'/'.$dir.'/documents'),
                'photos' => $this->files(rtrim($this->photoDirectory, '/').'/'.$dir),
            ];
        }

        // Par numéro de mandat ; les dossiers sans bien connu à la fin
        usort($contents, static fn (array $a, array $b) => [null === $a['refMandat'], $a['refMandat'], $a['dir']]
            <=> [null === $b['refMandat'], $b['refMandat'], $b['dir']]);

        return $this->render('admin/download_document/transaction.html.twig', [
            'contents' => $contents,
        ]);
    }

    #[Route('/property/{dir}/{name}', name: 'app_admin_download_document_property',
        requirements: ['dir' => '[A-Za-z0-9_-]+', 'name' => '[^/]+'], methods: ['GET'])]
    public function propertyDocument(string $dir, string $name): BinaryFileResponse
    {
        // Un simple nom de fichier, jamais un chemin ni un fichier caché
        if (basename($name) !== $name || str_starts_with($name, '.')) {
            throw $this->createNotFoundException();
        }
        $path = rtrim($this->docDirectory, '/').'/'.$dir.'/documents/'.$name;
        if (!is_file($path)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($path);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $name,
            // nom de repli ASCII pour l'en-tête (accents, espaces…)
            preg_replace('/[^A-Za-z0-9._-]/', '_', $name));

        return $response;
    }

    #[Route('/customers', name: 'app_admin_download_document_client')]
    public function customer(CustomerRepository $customerRepository): Response
    {
        // À partir de la base : clients ayant une pièce d'identité ou un Kbis enregistré
        $contents = [];
        foreach ($customerRepository->findAll() as $customer) {
            $files = [];
            foreach (['ci' => $customer->getCifilename(), 'kbis' => $customer->getKbisfilename()] as $type => $filename) {
                if ($filename) {
                    $files[] = ['type' => $type, 'name' => $filename, 'exists' => $this->customerFileExists($customer, $filename)];
                }
            }
            if ($files) {
                $contents[] = ['customer' => $customer, 'files' => $files];
            }
        }

        usort($contents, static fn (array $a, array $b) => [mb_strtolower((string) $a['customer']->getLastName()), mb_strtolower((string) $a['customer']->getFirstName())]
            <=> [mb_strtolower((string) $b['customer']->getLastName()), mb_strtolower((string) $b['customer']->getFirstName())]);

        return $this->render('admin/download_document/customer.html.twig', [
            'contents' => $contents,
        ]);
    }

    private function customerFileExists(\App\Entity\Gestapp\Customer $customer, string $filename): bool
    {
        if (basename($filename) !== $filename || str_starts_with($filename, '.')) {
            return false;
        }
        foreach ($this->customerDirectories->candidates($customer) as $dir) {
            if (is_file(rtrim($this->customerDirectory, '/').'/'.$dir.'/'.$filename)) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] noms des sous-dossiers (sans les fichiers ni les dossiers cachés) */
    private function subDirectories(string $directory): array
    {
        $dirs = [];
        foreach (is_dir($directory) ? scandir($directory) : [] as $entry) {
            if (!str_starts_with($entry, '.') && is_dir(rtrim($directory, '/').'/'.$entry)) {
                $dirs[] = $entry;
            }
        }

        return $dirs;
    }

    /** @return string[] noms des fichiers du dossier (ni sous-dossiers ni fichiers cachés) */
    private function files(string $directory): array
    {
        $files = [];
        foreach (is_dir($directory) ? scandir($directory) : [] as $entry) {
            if (!str_starts_with($entry, '.') && is_file($directory.'/'.$entry)) {
                $files[] = $entry;
            }
        }

        return $files;
    }
}
