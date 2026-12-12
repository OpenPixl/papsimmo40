<?php

namespace App\Controller\Gestapp;

use App\Entity\Gestapp\Photo;
use App\Entity\Gestapp\Property;
use App\Form\Gestapp\Property\AddMandatType;
use App\Enum\ChargeHonoraires;
use App\Form\Gestapp\Property\AddPropertyType;
use App\Form\Gestapp\Property\annonceType;
use App\Form\Gestapp\Property\InformationsType;
use App\Form\Gestapp\PropertyAvenantType;
use App\Form\Gestapp\PropertyEndMandatType;
use App\Form\Gestapp\PropertyImageType;
use App\Form\Gestapp\PropertyStep2Type;
use App\Form\Gestapp\PropertyType;
use App\Repository\Admin\ContactRepository;
use App\Repository\Admin\EmployedRepository;
use App\Repository\Gestapp\CadasterRepository;
use App\Repository\Gestapp\choice\propertyFamilyRepository;
use App\Repository\Gestapp\choice\propertyRubricRepository;
use App\Repository\Gestapp\choice\propertyRubricssRepository;
use App\Repository\Gestapp\ComplementRepository;
use App\Repository\Gestapp\PhotoRepository;
use App\Repository\Gestapp\Property\AvenantRepository;
use App\Repository\Gestapp\PropertyRepository;
use App\Repository\Gestapp\PublicationRepository;
use App\Repository\Gestapp\TransactionRepository;
use App\Service\ArchivePropertyService;
use App\Service\DirectoryService;
use App\Service\ftptransfertService;
use App\Service\PropertyService;
use App\Service\QrcodeService;
use App\Service\Transfert\TransfertPhotos;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/gestapp/property')]
class PropertyController extends AbstractController
{
    public function __construct(private readonly PropertyService $propertyService)
    {
    }

    #[Route('/changetypemandat/', name: 'op_gestapp_properties_changetypemandat', methods: ['GET'])]
    public function changeStatutMandat(PropertyRepository $propertyRepository, Request $request, EntityManagerInterface $em, HtmlSanitizerInterface $sanitizer): Response{
        $properties = $propertyRepository->findAll();
        foreach ($properties as $p){
            $annonce = $sanitizer->sanitize($p->getAnnonce());
            $annonce = preg_replace('/<span[^>]*>/', '', $annonce);
            $annonce = preg_replace('/<\/span>/', '', $annonce);
            $annonce = preg_replace('/<div[^>]*>/', '', $annonce);
            $annonce = preg_replace('/<\/div>/', '', $annonce);
            $p->setAnnonce($annonce);
            $em->flush($p);
        }
        return $this->json(['message'=>'Ok'], 200);
    }

    #[Route('/', name: 'op_gestapp_property_index', methods: ['GET'])]
    public function index(
        PropertyRepository $propertyRepository,
        PaginatorInterface $paginator,
        Request $request,
        PublicationRepository $publicationRepository,
        CadasterRepository $cadasterRepository,
        PhotoRepository $photoRepository,
        ComplementRepository $complementRepository,
        ArchivePropertyService $archiveProperty,
        PropertyService $propertyService,
        EntityManagerInterface $em
    ): Response
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        if($hasAccess == true){
            $data = $propertyRepository->listAllProperties();

            $expireAtOut = [];
            foreach ($data as $d){
                $dateEndMandat = $d['dateEndmandat'];
                $idpro = $propertyRepository->find($d['id']);

                if($dateEndMandat !== null){
                    $propertyService->expireAtOut($idpro, $publicationRepository, $em);
                    array_push($expireAtOut, $d['id']);
                }
            }

            $page = $request->get("page");
            if($page) {
                $properties = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', $page),
                    20
                );

                return $this->json([
                    'code'      => 200,
                    'message'   => "Ok",
                    'list' => $this->renderView('gestapp/property/_list.html.twig', [
                        'properties' => $properties,
                    ])
                ], 200);
            }

            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                20
            );

            return $this->render('gestapp/property/index.html.twig', [
                'properties' => $properties,
                'user' => $user,
                'expireAtOut' => count($expireAtOut)
            ]);

        }else{

            $data = $propertyRepository->listPropertiesByemployed($user);

            $page = $request->get("page");
            if($page) {
                $properties = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', $page),
                    20
                );

                return $this->json([
                    'code'      => 200,
                    'message'   => "Ok",
                    'list' => $this->renderView('gestapp/property/_list.html.twig', [
                        'properties' => $properties,
                    ])
                ], 200);
            }

            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                20
            );

            return $this->render('gestapp/property/index.html.twig', [
                'properties' => $properties,
                'user' => $user
            ]);
        }
    }

    // Affiche tous les biens immobiliers en location dans la section adaptée".
    #[Route('/allRentCommerce', name: 'op_gestapp_properties_allrentcommerce', methods: ['GET'])]
    public function AllRentCommerce(
        PropertyRepository $propertyRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response
    {
        // Récupération de la page si elle existe
        $page = $request;
        $data = $propertyRepository->AllCommercesRent();
        $properties = $paginator->paginate(
            $data,
            $request->query->getInt('page', 1),
            24
        );

        return $this->render('webapp/page/property/allproperties.html.twig', [
            'properties' => $properties,
            'page' => $request->query->getInt('page', 1),
        ]);
    }

    /**
     * Affiche tous les biens immobiliers en location dans la section adaptée".
     */
    #[Route('/allSaleCommerce', name: 'op_gestapp_properties_allsalecommerce', methods: ['GET'])]
    public function AllSaleCommerce(
        PropertyRepository $propertyRepository,
        PaginatorInterface $paginator,
        Request $request
    ): Response
    {
        // Récupération de la page si elle existe
        $page = $request;
        $data = $propertyRepository->AllCommercesSale();
        $properties = $paginator->paginate(
            $data,
            $request->query->getInt('page', 1),
            24
        );

        return $this->render('webapp/page/property/allproperties.html.twig', [
            'properties' => $properties,
            'page' => $request->query->getInt('page', 1),
        ]);
    }

    #[Route('/propertyDiffusion', name: 'op_gestapp_property_diffusion', methods: ['GET']) ]
    public function propertyDiffusion(PropertyRepository $propertyRepository)
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();
        if($hasAccess == true) {
            $listProperties = $propertyRepository->listPublication();
        }else{
            $listProperties = $propertyRepository->listPublicationEmployed($user->getId());
        }

        //dd($listProperties);

        $view = $this->renderView('gestapp/property/_listdiffusion.html.twig', [
            'listproperties' => $listProperties
        ]);

        //dd($view);

        return $this->json([
            'code' => 200,
            'message' => 'affichage de la liste',
            'listdiffusion' => $view
        ],200);
    }

    #[Route('/propertiesdiffuseurs', name: 'op_admin_contact_propertiesdiffuseurs', methods: ['GET','POST'])]
    public function propertiesdiffuseurs(
        Request $request,
        //Publication $publication,
        //PublicationRepository $publicationRepository,
        PropertyRepository $propertyRepository,
        ftptransfertService $ftptransfertService,
        PhotoRepository $photoRepository,
        complementRepository $complementRepository
    ): Response
    {
        $properties = $propertyRepository->findAll();

        $diffuseur = 'isPublishsuperimmo';

        // Service de dépot sur serveur le serveur FTP "Superimmo"
        $ftptransfertService->createfileForFTPTransfert(
            $propertyRepository,
            $photoRepository,
            $complementRepository,
            $diffuseur
        );

        //dd();

        return $this->render('gestapp/publication/showbyproperty.html.twig', [
            'publication' => $publication,
            'property' => $property,
            'form' => $form,
        ]);
    }

    #[Route('/listarchived', name: 'op_gestapp_property_listarchived', methods: ['GET'])]
    public function listArchived(
        PropertyRepository $propertyRepository,
        PhotoRepository $photoRepository,
        CadasterRepository $cadasterRepository,
        PublicationRepository $publicationRepository,
        ComplementRepository $complementRepository,
        TransactionRepository $transactionRepository,
        ArchivePropertyService $archivePropertyService,
        ContactRepository $contactRepository,
        PaginatorInterface $paginator,
        Request $request)
    {
        // dans ce cas, nous listons toutes les propriétés de chaque utilisateurs
        $properties = $propertyRepository->listAllPropertiesArchived();
        $countArchivedAtExpired = 0;

        foreach($properties as $p)
        {
            $now = new \DateTime('now');
            $property = $propertyRepository->find($p['id']);
            $dateArchivedAt = $property->getArchivedAt();
            $archivedAtExpired = [];
            if($now >= $dateArchivedAt){
                array_push($archivedAtExpired, $property->getId());
                //dd($archivedAtExpired);
                $archivePropertyService->DelArchived($property, $photoRepository, $cadasterRepository, $publicationRepository, $complementRepository, $transactionRepository,  $contactRepository);
            }
            if(count($archivedAtExpired) > 0){
                $countArchivedAtExpired = count($archivedAtExpired);
            }
            //$archiveProperty->onArchive($propertyRepository);
        }
        $data = $propertyRepository->listAllPropertiesArchived();
        //dd($data);
        $properties = $paginator->paginate(
            $data,
            $request->query->getInt('page', 1),
            10
        );

        return $this->json([
            'code'=> 200,
            'message' => "Les informations du bien ont été correctement ajoutées.",
            'listarchived' => $this->renderView('gestapp/property/_listarchived.html.twig',[
                'properties' => $data
            ]),
            'expiredArchived' => $countArchivedAtExpired
        ], 200);
    }

    #[Route('/listclosed', name: 'op_gestapp_property_listclosed', methods: ['GET'])]
    public function listClosed(
        PropertyRepository $propertyRepository,
        PhotoRepository $photoRepository,
        CadasterRepository $cadasterRepository,
        PublicationRepository $publicationRepository,
        ComplementRepository $complementRepository,
        TransactionRepository $transactionRepository,
        ArchivePropertyService $archivePropertyService,
        PaginatorInterface $paginator,
        Request $request)
    {
        // dans ce cas, nous listons toutes les propriétés de chaque utilisateurs
        $data = $propertyRepository->listAllPropertiesClosed();
        //dd($data);
        $properties = $paginator->paginate(
            $data,
            $request->query->getInt('page', 1),
            10
        );

        return $this->json([
            'code'=> 200,
            'message' => "Les informations du bien ont été correctement ajoutées.",
            'listclosed' => $this->renderView('gestapp/property/_listclosed.html.twig',[
                'properties' => $properties
            ]),
        ], 200);
    }

    #[Route('/getlistmandats', name:'op_gestapp_property_getlastmandat', methods: ['GET'])]
    public function getLastMandat(PropertyRepository $propertyRepository){

        // Tous les numéros attribués, archivés compris (0 = bien sans mandat)
        $used = array_map('intval', $propertyRepository->createQueryBuilder('p')
            ->select('DISTINCT p.RefMandat')
            ->where('p.RefMandat > 0')
            ->orderBy('p.RefMandat', 'DESC')
            ->getQuery()
            ->getSingleColumnResult());

        $last = $used[0] ?? 0;
        $taken = array_flip($used);

        // Les 3 numéros libres les plus hauts sous le dernier, dans une fenêtre de 20
        $holes = [];
        $floor = max(0, $last - 20);
        for ($n = $last - 1; $n > $floor && count($holes) < 3; $n--) {
            if (!isset($taken[$n])) {
                $holes[] = $n;
            }
        }

        return $this->json([
            'code' => 200,
            'refmandat' => $last,
            'holes' => $holes,        // ex. [220, 218]
            'listmandats' => $used,   // pour show.js
        ], 200);
    }

    #[Route('/inCreating', name: 'op_gestapp_property_inCreating', methods: ['GET'])]
    public function inCreating(PropertyRepository $propertyRepository): Response
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        if($hasAccess == true){
            $properties = $propertyRepository->listAllPropertiesIncreating();
            //dd($properties);
            return $this->render('gestapp/property/increating.html.twig', [
                'properties' => $properties,
            ]);
        }
        else{
            return $this->render('gestapp/property/increating.html.twig', [
                'properties' => $propertyRepository->findBy(['refEmployed'=>$user->getId(), 'isIncreating' => 1]),
            ]);
        }
    }

    #[Route('/new', name: 'op_gestapp_property_new', methods: ['GET', 'POST'])]
    public function new(Request $request, PropertyRepository $propertyRepository): Response
    {
        $user = $this->getUser()->getId();

        $property = new Property();
        $property->setRefEmployed($user);
        $form = $this->createForm(PropertyType::class, $property);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = str_replace(array( "\n", "\r" ), array( '', '' ), html_entity_decode($property['annonce']) );
            $annonceSlug = substr(strip_tags($data, '<br>'), 0, 59);
            $property->setAnnonceSlug($annonceSlug);
            $propertyRepository->add($property);
            return $this->redirectToRoute('op_gestapp_property_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestapp/property/new.html.twig', [
            'property' => $property,
            'form' => $form,
        ]);
    }

    #[Route('/duplicate/{id}', name:'op_gestapp_property_duplicate', methods: ['GET', 'POST'])]
    public function duplicate(
        Property $property,
        ComplementRepository $complementRepository,
        PublicationRepository $publicationRepository,
        PropertyRepository $propertyRepository,
        PropertyService $propertyService
    )
    {
        $user = $this->getUser();
        $hasAccess = $this->isGranted('ROLE_ADMIN');

        // Vérification si property été dupliqué
        $refs = $propertyService->getRefs($property, $propertyRepository);

        // Clonage des options de la propriété
        $complement = $property->getOptions();
        $dupcomplement = clone $complement;
        $complementRepository->add($dupcomplement);

        // Clonage des publications de la propriété
        $publication = $property->getPublication();
        $dupublication = clone $publication;
        $dupublication->setIsWebpublish(0);
        $dupublication->setIsPublishParven(0);
        $dupublication->setIsPublishMeilleur(0);
        $dupublication->setIsPublishleboncoin(0);
        $dupublication->setIsPublishseloger(0);
        $publicationRepository->add($dupublication);

        // Clonage de la propriété
        $dupproperty = clone $property;

        // Numéro de duplicata
        $dupproperty->setRef($refs['ref']);
        $dupproperty->setDupMandat($refs['dup']);
        $dupproperty->setOptions($dupcomplement);
        $dupproperty->setPublication($dupublication);
        $dupproperty->setIsIncreating(0);
        if($hasAccess == true){
            $dupproperty->setRefEmployed($user);
        }

        //dd($dupproperty);
        $propertyRepository->add($dupproperty);

        return $this->render('gestapp/property/show.html.twig', [
            'property' => $dupproperty,
            'complement' => $dupcomplement->getId(),
            'publication' => $dupproperty->getPublication(),
        ]);

    }

    #[Route('/transferate/{id}', name:'op_gestapp_property_transferate', methods: ['GET', 'POST'])]
    public function transferate(
        Property $property,
        ComplementRepository $complementRepository,
        PublicationRepository $publicationRepository,
        PropertyRepository $propertyRepository,
        EmployedRepository $employedRepository,
        PropertyService $propertyService,
        PhotoRepository $photoRepository,
        Request $request
    )
    {
        $idemployed = $request->request->get('SelectEmployed');
        $employed = $employedRepository->find($idemployed);

        // Vérification si property été dupliqué
        $refs = $propertyService->getRefs($property, $propertyRepository);

        // Clonage des options de la propriété
        $complement = $property->getOptions();
        $dupcomplement = clone $complement;
        $complementRepository->add($dupcomplement);

        // Clonage des publications de la propriété
        $publication = $property->getPublication();
        $dupublication = clone $publication;
        $dupublication->setIsWebpublish(0);
        $dupublication->setIsPublishParven(0);
        $dupublication->setIsPublishMeilleur(0);
        $dupublication->setIsPublishleboncoin(0);
        $dupublication->setIsPublishseloger(0);
        $publicationRepository->add($dupublication);

        // Clonage de la propriété
        $dupproperty = clone $property;

        // Numéro de duplicata
        $dupproperty->setRef($refs['ref']);
        $dupproperty->setRefEmployed($employed);
        $dupproperty->setDupMandat($refs['dup']);
        $dupproperty->setOptions($dupcomplement);
        $dupproperty->setPublication($dupublication);
        $dupproperty->setIsIncreating(0);

        //dd($dupproperty);
        $propertyRepository->add($dupproperty);

        return $this->redirectToRoute('op_gestapp_property_index');
    }

    #[Route('/add', name:'op_gestapp_property_add', methods: ['GET', 'POST'])]
    public function add(
        Request $request,
        PropertyRepository $propertyRepository,
        EmployedRepository $employedRepository,
        propertyFamilyRepository $familyRepository,
        propertyRubricRepository $rubricRepository,
        propertyRubricssRepository $rubricssRepository,
        EntityManagerInterface $em,
        QrcodeService $qrcodeService,
        PropertyService $propertyService
        )
    {
        // Récupération du collaborateur
        $user = $this->getUser();
        $employed = $employedRepository->find($user->getId());

        $form = $this->createForm(AddPropertyType::class, null, [
            'action' => $this->generateUrl('op_gestapp_property_add'),
            'method' => 'POST',
            'attr' => [
                'id' => 'AddProperty'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            // Partie mandat du bien
            $refMandat = $form->get('refMandat')->getData();
            if($refMandat == null){
                $refMandat = 0;
            }
            $isNomandat = $form->get('isNomandat')->getData();
            $destination = $form->get('destination')->getData();
            $typeMandat = $form->get('type_mandat')->getData();

            // ---
            // Contruction de la référence pour chaque propriété
            // A ne pas confondre avec le mandat
            // ---
            $date = new \DateTime();
            $lastproperty = $propertyRepository->findOneBy([], ['id'=>'desc']);
            if($lastproperty){
                $refNumDate = $date->format('Y').'-'.$date->format('m').$date->format('d').$date->format('s');        // contruction de la première partie de référence
                $RefMandat = $refMandat;
            }else{
                $refNumDate = $date->format('Y').'-'.$date->format('m').$date->format('d').$date->format('s');        // contruction de la première partie de référence
                $RefMandat = 22;
            }

            $family = $familyRepository->find(substr($destination, 0,-1));
            $data = $rubricRepository->firstbyfamily($family);
            $rubric =  $rubricRepository->find($data['id']);
            $data= $rubricssRepository->firstbyrubric($rubric);       // Création de l'entité Property
            $rubricss = $rubricssRepository->find($data['id']);

            $property = $propertyService->add_NewProperty($employed, $family, $rubric, $rubricss, $lastproperty, $refNumDate, $isNomandat, $RefMandat, $typeMandat);
            $property->setChargeHonoraires($form->get('chargeHonoraires')->getData() ?? ChargeHonoraires::Acquereur);
            $qrCode = $qrcodeService->qrcodeOneProperty($property);
            $property->setQrcodeUrl($qrCode);

            $em->persist($property);
            $em->flush();

            return $this->json([
                'code' => 200,
                'url' => $this->generateUrl('op_gestapp_property_show', ['id' => $property->getId()])
            ], 200);

        }

        return $this->render('gestapp/property/include/_addproperty.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/property/images/{id}', name: 'op_gestapp_property_images', methods: ['POST','GET'])]
    public function Images(
        Property $property,
        Request $request,
        PhotoRepository $photoRepository,
        PropertyRepository $propertyRepository,
        PropertyService $propertyService,
        transfertPhotos $transfertPhotos,
        EntityManagerInterface $em,
        SluggerInterface $slugger)
    {
        $form = $this->createForm(PropertyImageType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_property_images', ['id'=>$property->getId()]),
            'method' => 'POST',
            'attr' => [
                'id' => 'formProperty_image'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $photoFiles = $form->get('images')->getData();
            if ($photoFiles) {
                foreach($photoFiles as $photoFile){

                    // test de l'extension
                    $extension = $photoFile->guessExtension();
                    if($extension != 'jpg' && $extension != 'jpeg'){

                        return $this->json([
                            'code'=> 400,
                            'message' => "Le fichier '.$photoFile->getClientOriginalName().' n\'est pas une image",
                            'formView' => $this->renderView('gestapp/property/_formimage.html.twig', [
                                'form' => $form->createView()
                            ])
                        ], 200);
                    }

                    $lastphoto = $photoRepository->Lastphoto($property->getId());
                    if($lastphoto){
                        $position = $lastphoto->getPosition() + 1;
                    }else{
                        $position = 1;
                    }

                    // récupération du nom de repertoire du bien en lien avec les photos
                    $dir = $this->propertyService->getDir($property);

                    $nameApp = $transfertPhotos->getName($property);
                    $numMandat = $propertyService->getMandat($property);

                    $namePhoto = $nameApp.'-'.$numMandat.'-'.uniqid();

                    $photo = new Photo();

                    $newphotoFileName = $namePhoto.'.'.$photoFile->guessExtension();
                    $pathdir = $this->getParameter('property_photo_directory')."/".$dir."/";
                    // Move the file to the directory where brochures are stored
                    try {
                        if (is_dir($pathdir)){
                            $photoFile->move(
                                $pathdir,
                                $newphotoFileName
                            );
                        }else{
                            // Création du répertoire s'il n'existe pas.
                            mkdir($pathdir."/", 0775, true);
                            // Déplacement de la photo
                            $photoFile->move(
                                $pathdir,
                                $newphotoFileName
                            );
                        }

                    } catch (FileException $e) {
                        // ... handle exception if something happens during file upload
                    }
                    $photo->setPath($dir);
                    $photo->setGaleryFrontName($newphotoFileName);
                    $photo->setPosition($position);
                    $photo->setProperty($property);
                    $photo->setGaleryFrontName($newphotoFileName);
                    $em->persist($photo);
                    $em->flush();
                }
            }

            $photos = $photoRepository->findBy(['property'=>$property], ['position'=>'ASC']);

            return $this->json([
                'code'=> 200,
                'message' => "La photo du bien a été ajoutée",
                'liste' => $this->renderView('gestapp/photo/_listephoto.html.twig', [
                    'photos' => $photos,
                    'property' => $property
                ])
            ], 200);
        }

        return $this->render('gestapp/property/_formimage.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/property/editimage/{id}', name: 'op_gestapp_property_editimage', methods: ['POST','GET'])]
    public function editImage(Property $property, Request $request, PropertyRepository $propertyRepository)
    {
        $form = $this->createForm(PropertyImageType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_property_editimage', ['id'=>$property->getId()]),
            'method' => 'POST'
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $propertyRepository->add($property);
            return $this->redirectToRoute('op_gestapp_property_firstedit', ['id'=>$property->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestapp/property/editimage.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'op_gestapp_property_show', methods: ['GET'])]
    public function show(Property $property): Response
    {
        $complement = $property->getOptions();
        //dd($complement);

        return $this->render('gestapp/property/show.html.twig', [
            'property' => $property,
            'complement' => $complement->getId(),
            'publication' => $property->getPublication(),
        ]);
    }


    #[Route('/{id}/edit', name: 'op_gestapp_property_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Property $property, PropertyRepository $propertyRepository): Response
    {
        $complement = $property->getOptions();

        $form = $this->createForm(PropertyType::class, $property);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $annonce = $form->get('property_step1_annonce')->getData();
            $property->setAnnonce($annonce);

            $propertyRepository->add($property);
            return $this->redirectToRoute('op_gestapp_property_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('gestapp/property/edit.html.twig', [
            'property' => $property,
            'idProperty' => $property->getId(),
            'complement' => $complement->getId(),
            'publication' => $property->getPublication(),
            'form' => $form,
        ]);
    }

    #[Route('/{id}/updateCoordonnees/{coordonnees}', name: 'op_gestapp_property_updateCoordonnees', methods: ['POST'])]
    public function updateCoordonnees(Property $property, $coordonnees, EntityManagerInterface $em)
    {
        $latitude = explode('&', $coordonnees)[0];
        $longitude = explode('&', $coordonnees)[1];

        $property->setCoordLat($latitude);
        $property->setCoordLong($longitude);
        $em->flush();

        return $this->json([
            'code' => 200,
            'message' => 'Coordonnées correctement persistées en BDD.'
        ], 200);
    }

    #[Route('/informations/{id}', name: 'op_gestapp_property_informations', methods: ['GET', 'POST'])]
    public function informations(Request $request, Property $property, PropertyRepository $propertyRepository, PropertyService $propertyService, HtmlSanitizerInterface  $htmlSanitizer): Response
    {
        $form = $this->createForm(InformationsType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_property_informations', ['id'=>$property->getId()]),
            'method' => 'POST',
            'attr' => [
                'id' => 'formProperty_informations'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $refUpdate = $propertyService->getRefUpdate();
            $property->setRef($refUpdate);

            $propertyRepository->add($property);

            $view = $this->render('gestapp/property/Step/informations.html.twig', [
                'form' => $form,
                'property'=>$property,
            ]);

            return $this->json([
                'code'=> 200,
                'form' => $view->getContent(),
                'message' => 'Les informations du bien ont été intégrées en bas de données.',
                ], 200);
        }

        $view = $this->render('gestapp/property/Step/informations.html.twig', [
            'form' => $form,
            'property'=>$property,
        ]);

        return $this->json([
            'code'=> 200,
            'form' => $view->getContent(),
        ],200);
    }

    #[Route('/annonce/{id}', name: 'op_gestapp_property_annonce', methods: ['GET', 'POST'])]
    public function annonce(Request $request, Property $property, PropertyRepository $propertyRepository, HtmlSanitizerInterface  $htmlSanitizer): Response
    {
        //dd($property);
        $form = $this->createForm(annonceType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_property_annonce', ['id'=>$property->getId()]),
            'method' => 'POST',
            'attr' => ['id' => 'formProperty_annonce']
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // traitement du contenu de l'annonce
            $annonce = $htmlSanitizer->sanitize($property->getAnnonce());
            $annonce = preg_replace('/<span[^>]*>/', '', $annonce);
            $annonce = preg_replace('/<\/span>/', '', $annonce);
            $annonce = preg_replace('/<div[^>]*>/', '', $annonce);
            $annonce = preg_replace('/<\/div>/', '', $annonce);

            $property->setAnnonce($annonce);
            if(empty($property->getAnnonceDown()) || is_null($property->getAnnonceDown())){
                $property->setAnnonceDown('<p class="mb-0">Contact : '.$property->getRefEmployed()->getGsm().' ou '. $property->getRefEmployed()->getEmail() .'</p><p>Les informations sur les risques auxquels, ce bien est exposé sont disponibles sur le site Géorisques : www.georisques.gouv.fr</p>');
            }
            // traitement de la variable annonceSlug
            $array = array_slice(explode(' ', str_replace(array( "\n", "\r", "\u{A0}","</p><p>", "<br>"), array( '', '',' ', ' ', '' ), strip_tags($property->getAnnonce()))), 0, 10);
            $annonceSlug = implode(" ", $array) . "...";
            $property->setAnnonceSlug($annonceSlug);
            // Modification en BDD des changements
            $propertyRepository->add($property);

            $view = $this->render('gestapp/property/Step/annonce.html.twig', [
                'form' => $form,
                'property'=>$property,
            ]);

            return $this->json([
                'code'=> 200,
                'form' => $view->getContent(),
                'message' => 'Les information du bien ont été intégrées en bas de données.',
            ], 200);
        }

        $view = $this->render('gestapp/property/Step/annonce.html.twig', [
            'form' => $form,
            'property'=>$property,
        ]);

        return $this->json([
            'code'=> 200,
            'form' => $view->getContent(),
        ],200);
    }

    #[Route('/chiffres/{id}', name: 'op_gestapp_property_chiffres', methods: ['GET', 'POST'])]
    public function chiffres(
        Request $request,
        Property $property,
        PropertyRepository $propertyRepository,
        AvenantRepository $avenantRepository
    )
    {
        $form = $this->createForm(PropertyStep2Type::class, $property, [
            'action' => $this->generateUrl('op_gestapp_property_chiffres',['id'=>$property->getId()]),
            'method' => 'POST',
            'attr' => ['id' => 'formProperty_chiffres'],
        ]);

        $avenants = $avenantRepository->getAvenantsByProperty($property);

        $form->handleRequest($request);

        //dd($form);

        if ($form->isSubmitted() && $form->isValid()) {

            if($form->get('dpeEstimateEnergyDown') > $form->get('dpeEstimateEnergyUp'))
            {
                $view = $this->render('gestapp/property/Step/chiffres.html.twig', [
                    'form' => $form,
                    'property' => $property,
                    'avenants' => $avenants,
                ]);

                return $this->json([
                    'code'=> 200,
                    'message' => "les consommations basses d'énergie ne peuvent être supérieures aux consommations hautes.",
                    'data'=> [$property->getFamily()->getId(), $property->getRubric()->getId()],
                    'form' => $view->getContent(),
                ], 200);
            }

            $propertyRepository->add($property);

            $view = $this->render('gestapp/property/Step/chiffres.html.twig', [
                'form' => $form,
                'property'=>$property,
                'avenants' => $avenants,
            ]);

            return $this->json([
                'code'=> 200,
                'message' => "Les informations du bien ont été correctement ajoutées.",
                'data'=> [$property->getFamily()->getId(), $property->getRubric()->getId()],
                'form' => $view->getContent(),
            ], 200);

        }

        $view = $this->render('gestapp/property/Step/chiffres.html.twig', [
            'form' => $form,
            'property' => $property,
            'avenants' => $avenants,
        ]);

        return $this->json([
            'code'=> 200,
            'message' => "Les informations du bien ont été correctement ajoutées.",
            'data'=> [$property->getFamily()->getId(), $property->getRubric()->getId()],
            'form' => $view->getContent(),
        ], 200);
    }

    #[Route('/addmandat/{id}', name: 'op_gestapp_property_addmandat', methods: ['GET', 'POST'])]
    public function addMandat(
        Request $request,
        Property $property,
        PropertyRepository $propertyRepository,
        PhotoRepository $photoRepository,
        EntityManagerInterface $em,
        PropertyService $propertyService,
        TransfertPhotos $transfertPhotos,
    )
    {
        $form = $this->createForm(AddMandatType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_property_addmandat',['id'=>$property->getId()]),
            'method' => 'POST',
            'attr' => ['id' => 'formProperty_addmandat']
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $property->setIsNomandat(0);
            $em->persist($property);
            $em->flush();

            $photos = $photoRepository->findBy(['property' => $property->getId()], ['position' => 'ASC']);;
            if($photos){
                for ($i = 0; $i < count($photos); $i++) {
                    $photo = $photos[$i];
                    $filename = $photo->getGaleryFrontName();
                    $path = $photo->getPath();
                    $oldPath = $this->getParameter('property_photo_directory')."/".$path.'/'.$filename;
                    $nameApp = $transfertPhotos->getName($property);
                    $numMandat = $propertyService->getMandat($property);
                    $newname = $nameApp.'-'.$numMandat.'-'.$i;
                    $newPath = $this->getParameter('property_photo_directory')."/".$path.'/'.$newname;
                    if(file_exists($oldPath)){
                        rename($oldPath, $newPath);
                        $photo->setGaleryFrontName($newname);
                        $em->flush();
                    }
                }
            }

            return $this->json([
                'code' => 200,
                'message' => "Le numéro de mandat a été correctement ajouté."
                ], 200);
        }

        $view = $this->render('gestapp/property/_formaddmandat.html.twig', [
            'form' => $form,
            'property' => $property
        ]);

        return $this->json([
                'code'=> 200,
                'form' => $view->getContent(),
            ]
            , 200);
    }

    #[Route('/stepinformationsimg/{id}', name: 'op_gestapp_property_stepinformationsimg', methods: ['GET', 'POST'])]
    public function stepInformationsImag(Request $request, Property $property, PropertyRepository $propertyRepository)
    {

        $property->setImageFile($request->files->get('file'));
        $propertyRepository->add($property);

        return $this->json([
            'code'=> 200,
            'message' => "Les informations du bien ont été correctement ajoutées."
        ], 200);
    }

    #[Route('/{id}', name: 'op_gestapp_property_delete', methods: ['POST'])]
    public function delete(Request $request, Property $property, PropertyRepository $propertyRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$property->getId(), $request->request->get('_token'))) {
            $propertyRepository->remove($property);
        }

        return $this->redirectToRoute('op_gestapp_property_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/archived/{id}', name: 'op_gestapp_property_archived', methods: ['POST'])]
    public function archived(Request $request, Property $property, PropertyRepository $propertyRepository, PaginatorInterface $paginator): Response
    {
        $property->setIsArchived(1);
        $property->setArchivedAt(new \DateTime('+90 days'));
        $propertyRepository->add($property);

        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();
        if($hasAccess == true){
            $data = $propertyRepository->listAllProperties();
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
            $data2 = $propertyRepository->listAllPropertiesArchived();
            $propertiesArchived = $paginator->paginate(
                $data2,
                $request->query->getInt('page', 1),
                10
            );
        }else{
            // dans ce cas, nous listons les propriétés de l'utilisateurs courant
            $data = $propertyRepository->listPropertiesByemployed($user);
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
            $data2 = $propertyRepository->listAllPropertiesArchived();
            $propertiesArchived = $paginator->paginate(
                $data2,
                $request->query->getInt('page', 1),
                10
            );
        }

        return $this->json([
            'code'=> 200,
            'message' => "Le bien a été archivé sur le site.",
            'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                'properties' => $properties
            ]),
            'listeArchived' => $this->renderView('gestapp/property/_listarchived.html.twig', [
                'properties' => $propertiesArchived
            ])
        ], 200);
    }

    #[Route('/disarchived/{id}', name: 'op_gestapp_property_disarchived', methods: ['POST'])]
    public function disarchived(Request $request, Property $property, PropertyRepository $propertyRepository, PaginatorInterface $paginator): Response
    {
        $property->setIsArchived(0);
        $property->setArchivedAt(null);
        $propertyRepository->add($property);

        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();
        if($hasAccess == true){
            $data = $propertyRepository->listAllProperties();
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
            $data2 = $propertyRepository->listAllPropertiesArchived();
            $propertiesArchived = $paginator->paginate(
                $data2,
                $request->query->getInt('page', 1),
                10
            );
        }else{
            // dans ce cas, nous listons les propriétés de l'utilisateurs courant
            $data = $propertyRepository->listPropertiesByemployed($user);
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
            $data2 = $propertyRepository->listAllPropertiesArchived();
            $propertiesArchived = $paginator->paginate(
                $data2,
                $request->query->getInt('page', 1),
                10
            );
        }
        return $this->json([
            'code'=> 200,
            'message' => "Le bien a été archivé sur le site.",
            'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                'properties' => $properties
            ]),
            'listeArchived' => $this->renderView('gestapp/property/_listarchived.html.twig', [
                'properties' => $propertiesArchived
            ])
        ], 200);

    }

    #[Route('/disclosed/{id}', name: 'op_gestapp_property_disaclosed', methods: ['GET'])]
    public function disclosed(
        Request $request,
        Property $property,
        TransactionRepository $transactionRepository,
        PropertyRepository $propertyRepository,
        PaginatorInterface $paginator,
        EntityManagerInterface $em,
    ): Response
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        if($hasAccess == true){
            // décloture sur l'entité Property
            $property->setClosedFolder(0);
            $idproperty = $property->getId();
            // décloture sur l'entité Transaction
            $transaction = $transactionRepository->findOneBy(['property' =>$idproperty]);
            $transaction->setIsClosedfolder(0);
            $em->flush();

            // dans ce cas, nous listons toutes les propriétés de chaque utilisateurs
            $data = $propertyRepository->listAllPropertiesClosed();
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );

            return $this->json([
                'code'=> 200,
                'message' => "Le dossier a été décloturé. <br>Vous pouvez intervenir dessus.",
                'listClosed' => $this->renderView('gestapp/property/_listclosed.html.twig', [
                    'properties' => $properties
                ]),
            ], 200);
        }else{
            return $this->json([
                'code'=> 200,
                'message' => "Vous n'avez pas les privilèges suffisant pour réaliser cette opération.",
            ], 200);
        }


    }

    #[Route('/increatingdel/{id}', name:'op_gestapp_property_increatingdel', methods: ['POST'] )]
    public function increatingDel(Property $property, PropertyRepository $propertyRepository)
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();
        // Supression du bien sélectionné
        $propertyRepository->remove($property);
        // Affichage de la vue selon 'Employed' ou 'Admin'
        if($hasAccess == true){
            $properties = $propertyRepository->listAllPropertiesIncreating();
            //dd($properties);
            return $this->json([
                'code'=> 200,
                'message' => "Les informations du bien ont été correctement ajoutées.",
                'liste' => $this->renderView('gestapp/property/_increating.html.twig', [
                    'properties' => $properties
                ])
            ], 200);
        }else{
            $properties = $propertyRepository->listPropertiesByEmployedIncreating($user);
            //dd($properties);
            return $this->json([
                'code'=> 200,
                'message' => "Les informations du bien ont été correctement ajoutées.",
                'liste' => $this->renderView('gestapp/property/_increating.html.twig', [
                    'properties' => $properties
                ])
            ], 200);
        }
    }

    #[Route('/del/{id}', name:'op_gestapp_property_del', methods: ['POST', 'GET'] )]
    public function Del(
        Request $request,
        Property $property,
        PropertyRepository $propertyRepository,
        PhotoRepository $photoRepository,
        CadasterRepository $cadasterRepository,
        PublicationRepository $publicationRepository,
        ComplementRepository $complementRepository,
        ContactRepository $contactRepository,
        PaginatorInterface $paginator,
        DirectoryService $directoryService
    )
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        // on vérifie si le bien est en cours de transaction et que le dossier est clos ou pas
        $closedFolder = $property->isClosedFolder();

        if( $closedFolder === true){
            $nameProperty = $property->getName();
            return $this->json([
                'code'=> 200,
                'message' => '<p>Le bien : ' .$nameProperty. '<br> ne peut pas être supprimé pour l\'instant.</p>'
            ], 200);
        }else{

            // Suppression des fichiers
            $path = $this->getParameter('property_photo_directory');             // Chemin vers le dossier public
            $dir = $this->propertyService->getDir($property);               // répertoire spécifique du bien
            if(file_exists($path.$dir)){
                //dd($path.'properties/'.$dir);
                $directoryService->delRepertory($path.$dir);
            }
            $publication = $property->getPublication();
            $complement = $property->getOptions();
            // Supression des images liées à la propriété
            $photos = $photoRepository->findBy(['property' => $property]);
            foreach($photos as $photo){
                $photoRepository->remove($photo);
            }
            // supression des zones de cadastres liées à la propriété
            $cadasters = $cadasterRepository->findBy(['property' => $property]);
            foreach($cadasters as $cadaster){
                $cadasterRepository->remove($cadaster);
            }
            // suppressions des messages de contacts sur ce bien
            $contacts = $contactRepository->findBy(['property' => $property]);
            foreach($contacts as $contact){
                $contactRepository->remove($contact);
            }

            // Supression de la propriété
            $nameProperty = $property->getName();                   // pour afficher le nom du bien dans le toaster
            $propertyRepository->remove($property);
            $publicationRepository->remove($publication);
            $complementRepository->remove($complement);

            if($hasAccess == true){
                $data = $propertyRepository->listAllProperties();
                $properties = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', 1),
                    10
                );
                $data = $propertyRepository->listAllPropertiesArchived();
                $propertiesArchived = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', 1),
                    10
                );
            }else{
                $data = $propertyRepository->listAllProperties();
                $properties = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', 1),
                    10
                );
                // dans ce cas, nous listons les propriétés de l'utilisateurs courant
                $data = $propertyRepository->listPropertiesByemployed($user->getId());
                $propertiesArchived = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', 1),
                    10
                );
            }
            return $this->json([
                'code'=> 200,
                'message' => 'Les informations du bien : <br>' .$nameProperty. '<br> ont été correctement supprimé.',
                'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                    'properties' => $properties
                ]),
                'listeArchived' => $this->renderView('gestapp/property/_listarchived.html.twig', [
                    'properties' => $propertiesArchived
                ])
            ], 200);
        }
    }

    /**
     * Suppression en masse des propriétés sélectionnées par Checkbox
     */
    #[Route('/checkboxesdel', name:'op_gestapp_property_checkboxesdel', methods: ['POST'] )]
    public function CheckBoxesDel(Request $request)
    {
        $array = $request->getContent();
        //dd($array);
    }

    /**
     * Liste les 10 derniers biens immobiliers sur la page d'accueil.
     */
    #[Route('/lastproperty', name: 'op_gestapp_properties_lastproperty', methods: ['GET'])]
    public function LastProperty(PropertyRepository $propertyRepository)
    {
        $properties = $propertyRepository->fivelastproperties();

        //dd($properties);

        return $this->render('webapp/page/property/lastproperties.html.twig', [
            'properties' => $properties,
        ]);

    }

    /**
     * Affiche la description conmplete d'un bien sur la page "nos biens"
     */
    #[Route('/oneproperty/{id}', name: 'op_gestapp_properties_oneproperty', methods: ['GET'])]
    public function OneProperty(Property $property, PropertyRepository $propertyRepository, PhotoRepository $photoRepository, EmployedRepository $employedRepository)
    {
        // Element nécessaire au controller
        $oneproperty = $propertyRepository->oneProperty($property->getId());
        $complements = $property->getOptions();
        $equipments = $complements->getPropertyEquipment();
        $options = $complements->getPropertyOtheroption();
        $firstphoto = $photoRepository->FirstPhoto($property->getId());
        $employed = $employedRepository->find($property->getRefEmployed());
        //dd($oneproperty);

        return $this->render('webapp/page/property/oneproperty.html.twig', [
            'property' => $oneproperty,
            'equipments' => $equipments,
            'firstphoto' => $firstphoto,
            'options' => $options,
            'employed' => $employed
        ]);
    }

    #[Route('/addAvenant/{id}', name: 'op_gestapp_properties_addavenant', methods: ['POST'])]
    public function AddAvenant(Property $property, PropertyRepository $propertyRepository, Request $request)
    {
        $form = $this->createForm(PropertyAvenantType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_properties_addavenant',['id'=>$property->getId()]),
            'method' => 'POST'
        ]);
        $form->handleRequest($request);

        $numberAvenant = $property->getNumberAvenant();
        if(!$numberAvenant){
            $numberAvenant = 1;
        }else{
            $numberAvenant = ++$numberAvenant;
        }
        //dd($form->isValid());

        if ($form->isSubmitted() && $form->isValid()) {
            $property->setNumberAvenant($numberAvenant);
            $property->setDateAvenant(new \DateTime());
            $propertyRepository->add($property);

            return $this->json([
                'code'=> 200,
                'message' => "Les informations du bien ont été correctement ajoutées."

            ], 200);

        }

        //dd($form->getErrors());

        return $this->render('gestapp/property/Step/PriceAvenant.html.twig', [
            'property' => $property,
            'avenant' => $form
        ]);
    }

    /**
     * Mettre en place l'archivage d'un bien selon une date de fin de mandat
     */
    #[Route('/add_dateendmandat/{id}', name: 'op_gestapp_properties_adddateendmandat', methods: ['GET','POST'])]
    public function addDateEndMandat(Property $property, PropertyRepository $propertyRepository, Request $request, PaginatorInterface $paginator)
    {
        $form = $this->createForm(PropertyEndMandatType::class, $property, [
            'action' => $this->generateUrl('op_gestapp_properties_adddateendmandat',['id'=>$property->getId()]),
            'method' => 'POST'
        ]);

        $form->handleRequest($request);

        if($form->isSubmitted() && $form->isValid()){
            $propertyRepository->add($property, true);

            $hasAccess = $this->isGranted('ROLE_ADMIN');
            $user = $this->getUser();

            if($hasAccess == true){
                //$data = $propertyRepository->findAll();
                // dans ce cas, nous listons toutes les propriétés de chaque utilisateurs
                $data = $propertyRepository->listAllProperties();
                //dd($data);
                $properties = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', 1),
                    10
                );
                return $this->json([
                    'code'=> 200,
                    'message' => "L'annulation de fin de mandat est bien prise en compte",
                    'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                        'properties' => $properties,
                        'user' => $user
                    ])
                ], 200);
            }else{
                // dans ce cas, nous listons les propriétés de l'utilisateurs courant
                $data = $propertyRepository->listPropertiesByemployed($user);
                $properties = $paginator->paginate(
                    $data,
                    $request->query->getInt('page', 1),
                    10
                );
                return $this->json([
                    'code'=> 200,
                    'message' => "L'annulation de fin de mandat est bien prise en compte",
                    'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                        'properties' => $properties,
                        'user' => $user
                    ])
                ], 200);
            }
        }
        //dd($form);
        return $this->json([
            'form' => $this->render('gestapp/property/_formdateendmandat.html.twig', [
                'form' => $form,
                'property' => $property
            ])
        ], 200);

    }

    /**
     * Annule l'archivage d'un bien selon une date de fin de mandat
     */
    #[Route('/dis_dateendmandat/{id}', name: 'op_gestapp_properties_disdateendmandat', methods: ['GET','POST'])]
    public function disDateEndMandat(Property $property, PropertyRepository $propertyRepository, Request $request, PaginatorInterface $paginator)
    {
        $property->setDateEndmandat(null);
        $propertyRepository->add($property, true);

        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        if($hasAccess == true){
            //$data = $propertyRepository->findAll();
            // dans ce cas, nous listons toutes les propriétés de chaque utilisateurs
            $data = $propertyRepository->listAllProperties();
            //dd($data);
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
            return $this->json([
                'code'=> 200,
                'message' => "L'annulation de fin de mandat est bien prise en compte",
                'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                    'properties' => $properties,
                    'user' => $user
                ])
            ], 200);
        }else{
            // dans ce cas, nous listons les propriétés de l'utilisateurs courant
            $data = $propertyRepository->listPropertiesByemployed($user);
            $properties = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
            return $this->json([
                'code'=> 200,
                'message' => "L'annulation de fin de mandat est bien prise en compte",
                'liste' => $this->renderView('gestapp/property/_list.html.twig', [
                    'properties' => $properties,
                    'user' => $user
                ])
            ], 200);
        }
    }
}
