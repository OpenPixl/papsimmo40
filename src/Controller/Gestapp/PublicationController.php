<?php

namespace App\Controller\Gestapp;

use App\Entity\Gestapp\Publication;
use App\Form\Gestapp\PublicationType;
use App\Repository\Gestapp\ComplementRepository;
use App\Repository\Gestapp\PhotoRepository;
use App\Repository\Gestapp\PropertyRepository;
use App\Repository\Gestapp\PublicationRepository;
use App\Service\ftptransfertService;
use App\Service\PropertyService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/gestapp/publication')]
class PublicationController extends AbstractController
{
    #[Route('/', name: 'app_gestapp_publication_index', methods: ['GET'])]
    public function index(PublicationRepository $publicationRepository): Response
    {
        return $this->render('gestapp/publication/index.html.twig', [
            'publications' => $publicationRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_gestapp_publication_new', methods: ['GET', 'POST'])]
    public function new(Request $request, PublicationRepository $publicationRepository): Response
    {
        $publication = new Publication();
        $form = $this->createForm(PublicationType::class, $publication);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $publicationRepository->add($publication);
            return $this->redirectToRoute('app_gestapp_publication_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestapp/publication/new.html.twig', [
            'publication' => $publication,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_gestapp_publication_show', methods: ['GET'])]
    public function show(Publication $publication): Response
    {
        return $this->render('gestapp/publication/show.html.twig', [
            'publication' => $publication,
        ]);
    }

    #[Route('/showbyproperty/{id}', name: 'op_admin_contact_showbyproperty', methods: ['GET','POST'])]
    public function showByProperty(
        Request $request,
        Publication $publication,
        PublicationRepository $publicationRepository,
        PropertyRepository $propertyRepository,
        ftptransfertService $ftptransfertService,
        PhotoRepository $photoRepository,
        complementRepository $complementRepository
    ): Response
    {
        $property = $propertyRepository->findOneBy(['publication'=>$publication->getId()]);

        $form = $this->createForm(PublicationType::class, $publication,[
            'action' => $this->generateUrl('op_admin_contact_showbyproperty', ['id' => $publication->getId()]),
            'method' => 'POST',
            'attr' => [
                'id' => 'formProperty_Publication',
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $publicationRepository->add($publication);
            // mettre la propriété en fin de parcours création
            $property->setIsIncreating(0);

            $propertyRepository->add($property);

            // Service de dépot sur serveur le serveur FTP "figaroImmo"
            $ftptransfertService->figaroFTP(
                $propertyRepository,
                $photoRepository,
                $complementRepository,
            );

            // Service de dépot sur serveur le serveur FTP "GreenAcres"
            $ftptransfertService->greenacresFTP(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            // Service de dépot sur serveur le serveur FTP "Superimmo"
            $ftptransfertService->superimmo(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );
            // Service de dépot sur serveur le serveur FTP "ht_louer"
            $ftptransfertService->ht_louer(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );
            // Service de dépot sur serveur le serveur FTP "alentoor"
            $ftptransfertService->alentoor(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            // Service de dépot sur serveur le serveur FTP "ubiflow"
            $ftptransfertService->ubiflow(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            // Service de dépot sur serveur le serveur FTP "leboncoin"
            $ftptransfertService->leboncoin(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            // Service de dépot sur serveur le serveur FTP "clefsmoi"
            $ftptransfertService->clefsmoi(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            // Service de dépot sur serveur le serveur FTP "EtreProprio"
            $ftptransfertService->etreproprio(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            // Service de dépot sur serveur le serveur FTP "EtreProprio"
            $ftptransfertService->trackerImmo(
                $propertyRepository,
                $photoRepository,
                $complementRepository
            );

            $view = $this->render('gestapp/publication/showbyproperty.html.twig', [
                'publication' => $publication,
                'property' => $property,
                'form' => $form,
            ]);

            return $this->json([
                'code'=> 200,
                'message' => 'Les modifications de publications ont été intégrées dans la base de données.',
                'form' => $view->getContent(),
            ], 200);

        }

        $view = $this->render('gestapp/publication/showbyproperty.html.twig', [
            'publication' => $publication,
            'property' => $property,
            'form' => $form,
        ]);

        return $this->json([
            'code'=> 200,
            'form' => $view->getContent(),
        ], 200);
    }

    #[Route('/{id}/edit', name: 'app_gestapp_publication_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Publication $publication, PublicationRepository $publicationRepository): Response
    {
        $form = $this->createForm(PublicationType::class, $publication);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $publicationRepository->add($publication);
            return $this->redirectToRoute('app_gestapp_publication_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestapp/publication/edit.html.twig', [
            'publication' => $publication,
            'form' => $form,
        ]);
    }

    // Lister les biens par diffuseur : aperçu, en texte brut, du fichier d'annonces construit comme
    // ftptransfertService::selogerFTP() / figaroFTP() (mêmes biens, même arrayRow) ; aucun envoi FTP, aucun fichier écrit
    #[Route('/listdiffuseur/{diffuseur}', name: 'app_gestapp_publication_seloger', methods: ['GET'])]
    public function listdiffuseur(string $diffuseur, PropertyRepository $propertyRepository, PropertyService $propertyService): Response
    {
        $diffuseurs = [
            'SL' => ['publications' => 'SL', 'refDossier' => 'RC1860977'],
            'FIG' => ['publications' => 'Figaro', 'refDossier' => '107428'],
        ];
        if (!isset($diffuseurs[$diffuseur])) {
            throw $this->createNotFoundException('Diffuseur inconnu : SL ou FIG.');
        }
        $properties = 'SL' === $diffuseur ? $propertyRepository->reportpropertycsv3() : $propertyRepository->reportpropertyfigaroFTP();
        $version = '4.11';                                                      // version du format

        $rows = [];
        foreach ($properties as $property) {
            $propriete = $propertyRepository->find($property['id']);
            $destination = $propertyService->getDestination($propriete);
            // énergies : même source que l'export réel de chaque diffuseur
            $energies = 'SL' === $diffuseur ? $propriete->getOptions()->getEnergies() : $propertyService->getEnergies($propriete);
            $dates = $propertyService->getDates($property);
            $url = $propertyService->getUrlPhotos($property);
            $titrephoto = $propertyService->getTitrePhotos($property);

            [$nord, $est, $sud, $ouest] = array_map(fn ($o) => (int) ($o === $property['orientation']), ['nord', 'est', 'sud', 'ouest']);
            $infos = $diffuseurs[$diffuseur] + [
                'version' => $version, 'nord' => $nord, 'ouest' => $ouest, 'sud' => $sud, 'est' => $est,
                'terrace' => $property['terrace'] ? 1 : 0,
                'typeMandat' => 1 === $property['isWithExclusivity'] ? 'oui' : 'non',
            ];

            $data = $propertyService->arrayRow($propriete, $destination, $energies, $dates, $infos, $url, $titrephoto, $property, $version);
            ksort($data);
            $rows[] = implode('!#', $data);
        }

        return new Response(implode("\n", $rows), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    #[Route('/{id}', name: 'app_gestapp_publication_delete', methods: ['POST'])]
    public function delete(Request $request, Publication $publication, PublicationRepository $publicationRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$publication->getId(), $request->request->get('_token'))) {
            $publicationRepository->remove($publication);
        }

        return $this->redirectToRoute('app_gestapp_publication_index', [], Response::HTTP_SEE_OTHER);
    }
}
