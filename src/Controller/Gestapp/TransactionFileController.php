<?php

namespace App\Controller\Gestapp;

use App\Entity\Gestapp\Property;
use App\Entity\Gestapp\Property\Avenant;
use App\Entity\Gestapp\Transaction;
use App\Security\Voter\TransactionDocumentVoter;
use App\Service\PropertyService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Téléchargement contrôlé des documents de transaction (stockés hors de public/).
 * Sous ^/gestapp/transaction et ^/gestapp/property/avenant : access_control exige déjà ROLE_EMPLOYED.
 * Servis « inline » : l'aperçu en iframe fonctionne, le lien « Télécharger » garde son attribut download.
 */
final class TransactionFileController extends AbstractController
{
    public function __construct(
        #[Autowire('%property_doc_directory%')] private string $docDirectory,
        private PropertyService $propertyService,
    ) {}

    #[Route('/gestapp/transaction/{id}/document/{name}', name: 'op_gestapp_transaction_document',
        requirements: ['id' => '\d+'], methods: ['GET'])]
    public function transactionDocument(Transaction $transaction, string $name): BinaryFileResponse
    {
        $this->denyAccessUnlessGranted(TransactionDocumentVoter::VIEW, $transaction);

        // Seuls les noms enregistrés pour CETTE transaction sont servis
        if (!\in_array($name, $this->documentNames($transaction), true)) {
            throw $this->createNotFoundException();
        }

        $property = $transaction->getProperty() ?? throw $this->createNotFoundException();

        return $this->serveFromDirs($this->candidateDirectories($property), $name);
    }

    #[Route('/gestapp/property/avenant/{id}/document', name: 'op_gestapp_property_avenant_document',
        requirements: ['id' => '\d+'], methods: ['GET'])]
    public function avenantDocument(Avenant $avenant): BinaryFileResponse
    {
        $property = $avenant->getProperty();
        $name = $avenant->getAvenantName();
        if (!$property || !$name) {
            throw $this->createNotFoundException();
        }

        // Un avenant est rattaché au bien : accès si l'on a accès à l'une de ses transactions
        $allowed = $this->isGranted('ROLE_ADMIN');
        foreach ($property->getTransactions() as $transaction) {
            $allowed = $allowed || $this->isGranted(TransactionDocumentVoter::VIEW, $transaction);
        }
        if (!$allowed) {
            throw $this->createAccessDeniedException();
        }

        return $this->serveFromDirs($this->candidateDirectories($property, $avenant->getPathDir()), $name);
    }

    /** @return string[] */
    private function documentNames(Transaction $transaction): array
    {
        $names = [
            $transaction->getPromisePdfFilename(),
            $transaction->getActePdfFilename(),
            $transaction->getTracfinPdfFilename(),
            $transaction->getInvoicePdfFilename(),
            $transaction->getHonorairesPdfFilename(),
        ];
        foreach ($transaction->getAddCollTransacs() as $coll) {
            $names[] = $coll->getInvoicePdfFilename();
        }
        if ($annulation = $transaction->getAnnulation()) {
            $names[] = $annulation->getSupportName();
            $names[] = $annulation->getSupportFact();
            $names[] = $annulation->getSupportFactColl();
        }
        foreach ($transaction->getActes() as $acte) {
            $names[] = $acte->getActeFilename();
        }
        foreach ($transaction->getProperty()?->getAvenants() ?? [] as $avenant) {
            $names[] = $avenant->getAvenantName();
        }

        return array_values(array_filter($names));
    }

    /** @param string[] $dirs */
    private function serveFromDirs(array $dirs, string $name): BinaryFileResponse
    {
        // Nom enregistré en base : un simple nom de fichier, jamais un chemin
        if (basename($name) !== $name || str_starts_with($name, '.')) {
            throw $this->createNotFoundException();
        }
        foreach ($dirs as $dir) {
            $path = rtrim($this->docDirectory, '/').'/'.$dir.'/documents/'.$name;
            if (is_file($path)) {
                $response = new BinaryFileResponse($path);
                $response->setPrivate();
                $response->headers->addCacheControlDirective('no-store');
                $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $name,
                    // nom de repli ASCII pour l'en-tête (accents, espaces…)
                    preg_replace('/[^A-Za-z0-9._-]/', '_', $name));

                return $response;
            }
        }

        throw $this->createNotFoundException();
    }

    /**
     * Les conventions de nommage du dossier du bien coexistent dans le code
     * (PropertyService::getDir, ref avec « / » remplacé, ref suivie d'un « - », pathDir des avenants).
     *
     * @return string[]
     */
    private function candidateDirectories(Property $property, ?string $extraDir = null): array
    {
        $ref = str_replace('/', '-', (string) $property->getRef());
        // « {ref}- » : dossier créé à tort par l'ancien calcul d'AnnulationController (corrigé)
        $dirs = [$ref, $ref.'-'];
        try {
            array_unshift($dirs, $this->propertyService->getDir($property));
        } catch (\Throwable) {
            // ref ou refnumdate dans un ancien format : on se rabat sur les autres conventions
        }
        if ($extraDir) {
            $dirs[] = trim(preg_replace('#/?documents/?$#', '', $extraDir), '/');
        }

        // Les valeurs viennent de la base : on écarte tout ce qui ressemble à un chemin
        return array_unique(array_filter($dirs,
            static fn (string $d) => '' !== trim($d, '-') && !str_contains($d, '/') && !str_contains($d, '..')));
    }
}
