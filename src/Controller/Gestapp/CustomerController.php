<?php

namespace App\Controller\Gestapp;

use App\Controller\Admin\SearchController;
use App\Entity\Gestapp\choice\CustomerChoice;
use App\Entity\Gestapp\Customer;
use App\Entity\Gestapp\Property;
use App\Form\Gestapp\Customer2Type;
use App\Form\Gestapp\CustomerRespType;
use App\Form\Gestapp\CustomerType;
use App\Form\SearchCustomersType;
use App\Repository\Admin\EmployedRepository;
use App\Repository\Gestapp\choice\CustomerChoiceRepository;
use App\Repository\Gestapp\CustomerRepository;
use App\Repository\Gestapp\PropertyRepository;
use App\Repository\Gestapp\TransactionRepository;
use App\Service\EmailService;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\String\Slugger\SluggerInterface;

#[Route('/gestapp/customer')]
class CustomerController extends AbstractController
{
    private $router;
    private EmailService $emailService;
    private function getFormErrors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = $error->getMessage();
        }
        return $errors;
    }

    public function __construct(RouterInterface $router, EmailService $emailService)
    {
        $this->router = $router;
        $this->emailService = $emailService;
    }

    #[Route('/renamedir', name: 'op_gestapp_customer_renamedir',  methods: ['GET', 'POST'])]
    public function renameDir(CustomerRepository $customerRepository, SluggerInterface $slugger, EntityManagerInterface $em){
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $customers  = $customerRepository->findAll();
        foreach ($customers as $customer){
            $tclient = $customer->getTypeClient();
            if($tclient == 'particulier'){
                $firstname = $customer->getFirstName();
                $lastname = $customer->getLastName();
                $maidenname = $customer->getMaidenName();
                $pathheader = $this->getParameter('customer_ci_directory') . '/' .$customer->getSlug().'_'.$customer->GetId();
                if($maidenname){
                    $slugCustomer = $slugger->slug($firstname.'-'.$maidenname)->lower();
                }else{
                    $slugCustomer = $slugger->slug($firstname.'-'.$lastname)->lower();
                }
                $customer->setSlug($slugCustomer);
                $em->flush();
                if(is_dir($pathheader)){
                    $files = scandir($pathheader);
                    foreach ($files as $file) {
                        if (in_array($file, ['.', '..'])) {
                            continue;
                        }
                        if (str_starts_with($file, 'ci-') && is_file($file)) {
                            $found = true;

                            $newName = substr($file, 3); // Supprime "ci-"
                            if (file_exists($newName)) {
                                echo "Le fichier $newName existe déjà. Renommage annulé.\n";
                                continue;
                            }

                            if (rename($file, $newName)) {
                                echo "Fichier '$file' renommé en '$newName'.\n";
                            } else {
                                echo "Erreur lors du renommage de '$file'.\n";
                            }
                        }
                    }
                }
            }else{
                $name = $customer->getNameStructure();
                if($name){
                    $customer->setSlugStructure($slugger->slug($name));
                    $em->flush();
                }
            }
        }

        return $this->json([
            'code'=> 200,
        ], 200);
    }

    #[Route('/', name: 'op_gestapp_customer_index', methods: ['GET'])]
    public function index(CustomerRepository $customerRepository,PaginatorInterface $paginator, Request  $request): Response
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        if($hasAccess == true){
            // on liste tous les clients quelques soit les utilisateurs
            $data = $customerRepository->findAllCustomer();

            $customers = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
        }else{
            // on liste tous les clients quelques soit les utilisateurs
            $data = $customerRepository->findAllCustomerByEmployed($user);

            $customers = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
        }

        return $this->render('gestapp/customer/index.html.twig', [
            'customers' => $customers,
        ]);
    }

    #[Route('/getCustomer', name: 'op_gestapp_customer_getcustomer', methods: ['GET'])]
    public function getCustomer(CustomerRepository $customerRepository) : JsonResponse
    {
        $customers = $customerRepository->findAll();

        $data = [];
        foreach($customers as $customer){
            $data[] = [
                'value' => $customer->getId(),
                'text' => $customer->getFirstName().' '.$customer->getLastName(),
            ];
        }
        return new JsonResponse($data);

    }

    #[Route('/byproperty/{id}', name: 'op_gestapp_customer_listbyproperty', methods: ['GET'])]
    public function listByProperty(CustomerRepository $customerRepository, Property $property, Request $request): Response
    {
        $view = $this->render('gestapp/customer/listByProperty.html.twig', [
            'customers' => $customerRepository->listByProperty($property),
            'property' => $property,
        ]);

        return $this->json([
            'code'=> 200,
            'form' => $view->getContent(),
        ], 200);
    }

    #[Route('/byproperty/searchcustomer/{idproperty}', name: 'op_gestapp_customer_searchcustomer', methods: ['GET', 'POST'])]
    public function listsearchcustomer(CustomerRepository $customerRepository, Request $request, $idproperty): Response
    {
        $form = $this->createForm(SearchCustomersType::class, [
            'action' => $this->generateUrl('op_gestapp_customer_searchcustomer', [
                'idproperty' => $idproperty
            ]),
            'method' => 'POST',
            'attr' => [
                'id' => 'formProperty_searchCustomer'
            ]
        ]);
        $search = $form->handleRequest($request);

        if($form->isSubmitted() && $form->isValid())
        {
            $customers = $customerRepository->SearchCustomers($search->get('word')->getData());

            return $this->json([
                'code'=> 200,
                'message' => "La recherche à aboutie",
                'liste' => $this->renderView('gestapp/customer/search/_liste.html.twig', [
                    'customers' => $customers,
                    'idproperty' => $idproperty
                ])
            ]);
        }

        // intégration dans ce controller du formulaire de recherche des clients
        return $this->render('gestapp/customer/search/_listsearch.html.twig', [
            'idproperty' => $idproperty,
            'form' => $form->createView()
        ]);
    }

    #[Route('/searchcustomer/', name: 'op_gestapp_customer_search', methods: ['POST'])]
    public function searchCustomer(Request $request, CustomerRepository $customerRepository)
    {
        $data = json_decode($request->getContent(), true);
        $customers = $customerRepository->SearchCustomers($data['word']);

        return $this->json([
            'liste' => $this->renderView('gestapp/customer/include/_list.html.twig', [
                'customers' => $customers,
            ])
        ], 200);
    }

    #[Route('/byproperty/addsearchcustomer/{id}/{idproperty}', name: 'op_gestapp_customer_addsearchcustomer', methods: ['POST'])]
    public function addSearchCustomer(
        Customer $customer,
        CustomerRepository $customerRepository,
        $idproperty,
        PropertyRepository $propertyRepository,
        CustomerChoiceRepository $customerChoiceRepository,
        EntityManagerInterface $em,
    )
    {
        $customerChoice = $customerChoiceRepository->find(1);
        $customer->setCustomerChoice($customerChoice);
        $em->flush();

        $property = $propertyRepository->find($idproperty);
        $property->addCustomer($customer);
        $propertyRepository->add($property);

        $customers = $customerRepository->listByProperty($property);

        // correction à apporter
        return $this->json([
            'code'=> 200,
            'message' => "Le vendeur a été ajouté",
            'liste' => $this->renderView('gestapp/customer/include/_listecustomers.html.twig', [
                'customers' => $customers,
                'idproperty' => $idproperty,
            ])
        ]);
    }

    #[Route('/new', name: 'op_gestapp_customer_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        CustomerRepository $customerRepository,
        EmployedRepository $employedRepository,
        PropertyRepository $propertyRepository,
        CustomerChoiceRepository $customerChoiceRepository,
        EntityManagerInterface $em,
    ): Response
    {
        $user = $this->getUser()->getId();
        $employed = $employedRepository->find($user);

        $customer = new Customer();
        $customer->setRefEmployed($employed);
        $customer->setCustomerChoice($customerChoiceRepository->find(1));
        $customer->setTypeClient('particulier');
        $em->persist($customer);
        $em->flush();

        $form = $this->createForm(CustomerType::class, $customer, [
            'action' => $this->generateUrl('op_gestapp_customer_edit', [
                'id' => $customer->getId()
            ]),
            'method' => 'POST',
            'attr'=> [
                'id' => 'formCustomer_add'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Préparation des éléments de configuration
            $date = new \DateTime();
            $refCustomer = $date->format('Y').'/'.$date->format('m').'-'.substr($form->get('lastName')->getData(), 0,4 );
            // Hydratation des champs
            $customer->setRefCustomer($refCustomer);
            $customer->setRefEmployed($employed);
            // Ajout en BDD du nouveau client
            $em->flush();
            return $this->redirectToRoute('op_gestapp_customer_index', [], Response::HTTP_SEE_OTHER);
        }

        if ($request->isXmlHttpRequest() || in_array('application/json', $request->getAcceptableContentTypes())) {
            $view = $this->render('gestapp/customer/_form.html.twig', [
                'customer' => $customer,
                'form' => $form
            ]);

            return $this->json([
                'code' => 422,
                'message' => 'Le formulaire présente une ou des erreurs.<br><span class="mt-1 mb-1 fw-semibold text-warning">'. implode('<br>', $this->getFormErrors($form)). '</span>',
                'formView' => $view->getContent()
                ],200);
        }

        //dd('erreur soumission');

        return $this->render('gestapp/customer/new.html.twig', [
            'customer' => $customer,
            'form' => $form,
        ]);
    }

    #[Route('/addcustomerjson/{idproperty}', name: 'op_gestapp_customer_addcustomerjson',  methods: ['GET', 'POST'])]
    public function addCustomerJson(
        Request $request,
        CustomerRepository $customerRepository,
        EmployedRepository $employedRepository,
        PropertyRepository $propertyRepository,
        CustomerChoiceRepository $customerChoiceRepository,
        EntityManagerInterface $em,
        $idproperty
    )
    {
        $user = $this->getUser()->getId();

        $employed = $employedRepository->find($user);
        $property = $propertyRepository->find($idproperty);

        $customer = new Customer();
        $customer->setRefEmployed($employed);
        $customer->setCustomerChoice($customerChoiceRepository->find(1));
        $customer->setTypeClient('particulier');
        $customer->addProperty($property);
        $em->persist($customer);
        $em->flush();

        $form = $this->createForm(CustomerType::class, $customer, [
            'action'=> $this->generateUrl('op_gestapp_customer_editcustomerjson', [
                'id' => $customer->getId(),
                'idproperty' => $idproperty
            ]),
            'method'=>'POST',
            'attr'=> [
                'id' => 'formCustomer_edit'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {

            if($form->isValid()){
                $url = $request->headers->get('referer');

                // Contruction de la référence pour chaque client
                $date = new \DateTime();
                $refCustomer = $date->format('Y').'/'.$date->format('m').'-'.substr($form->get('firstName')->getData(), 0,3 ).substr($form->get('lastName')->getData(), 0,3 );
                $customer->setRefCustomer($refCustomer);
                $customer->setRefEmployed($employed);

                if($url){
                    $path = parse_url($url, PHP_URL_PATH);
                    $PathShowProperty = $this->router->generate('op_gestapp_property_show', ['id' => $idproperty]);
                    if($path === $PathShowProperty){
                        $customerChoice = $customerChoiceRepository->find(1);
                        $customer->setCustomerChoice($customerChoice);
                    }else{
                        $customerChoice = $customerChoiceRepository->find(2);
                        $customer->setCustomerChoice($customerChoice);
                    }
                }

                $customer->addProperty($property);
                $customer->setFinished(1);
                // Ajout en BDD du nouveau client
                $customerRepository->add($customer);

                // liste tous les clients attachés à leur propriété
                $customers = $customerRepository->listbyproperty($property);

                return $this->json([
                    'code'=> 200,
                    'message' => "Le vendeur a été correctement ajouté.",
                    'liste' => $this->renderView('gestapp/customer/_listecustomers.html.twig', [
                        'customers' => $customers,
                        'idproperty' => $idproperty
                    ]),
                ], 200);
            }

            $view = $this->renderView('gestapp/customer/_form2.html.twig', [
                'customer' => $customer,
                'form' => $form
            ]);

            return $this->json([
                'code' => 422,
                'message' => 'Le formulaire présente une ou des erreurs.<br><span class="mt-1 mb-1 fw-semibold text-warning">'. implode(', ', $this->getFormErrors($form)). '</span><br>A vous de corriger celles-ci',
                'formView' => $view,
                'deleteUrl' => $this->generateUrl('op_gestapp_customer_del', [
                    'id' => $customer->getId()
                ])
            ],200);

        }

        //dd('erreur soumission');

        $view = $this->render('gestapp/customer/add.html.twig', [
            'customer' => $customer,
            'form' => $form
        ]);

        return $this->json([
            'code' => 200,
            'message' => 'formulaire présenté',
            'formView' => $view->getContent(),
            'deleteUrl' => $this->generateUrl('op_gestapp_customer_del', [
                'id' => $customer->getId(),
            ])
        ]);
    }

    #[Route('/addprospectjson/{idproperty}', name: 'op_gestapp_customer_addprospectjson',  methods: ['GET', 'POST'])]
    public function addProspectJson(
        Request $request,

        CustomerRepository $customerRepository,
        EmployedRepository $employedRepository,
        PropertyRepository $propertyRepository,
        TransactionRepository $transactionRepository,
        CustomerChoiceRepository $customerChoiceRepository,
        $idproperty
    )
    {
        $user = $this->getUser()->getId();
        $employed = $employedRepository->find($user);
        $property = $propertyRepository->find($idproperty);
        $customerChoice = $customerChoiceRepository->find(1);

        $customer = new Customer();
        $form = $this->createForm(Customer2Type::class, $customer, [
            'action'=> $this->generateUrl('op_gestapp_customer_addcustomerjson', [
                'idproperty' => $idproperty
            ]),
            'method'=>'POST'
        ]);
        $form->handleRequest($request);



        if ($form->isSubmitted() && $form->isValid()) {

            $prospect = $customerChoiceRepository->find(3);

            // Contruction de la référence pour chaque propriété
            $date = new \DateTime();
            $refCustomer = $date->format('Y').'/'.$date->format('m').'-'.substr($form->get('firstName')->getData(), 0,3 ).substr($form->get('lastName')->getData(), 0,3 );
            $customer->setRefCustomer($refCustomer);
            $customer->setRefEmployed($employed);
            $customer->setCustomerChoice($customerChoice);
            $customer->addProperty($property);
            $customer->setCustomerChoice($prospect);

            // Ajout en BDD du nouveau client
            $customerRepository->add($customer);

            // liste tous les clients attachés à leur propriété
            $customers = $customerRepository->listbyproperty($property);

            return $this->json([
                'code'=> 200,
                'message' => "Le vendeur a été correctement ajouté.",
                'liste' => $this->renderView('gestapp/customer/_listecustomers.html.twig', [
                    'customers' => $customers,
                    'idproperty' => $idproperty
                ])
            ], 200);
        }

        //dd('erreur soumission');

        $view = $this->render('gestapp/customer/add.html.twig', [
            'customer' => $customer,
            'form' => $form
        ]);

        return $this->json([
            'code' => 200,
            'message' => 'formulaire présenté',
            'formView' => $view->getContent()
        ]);
    }

    #[Route('/addRespStructjson/{id}', name: 'op_gestapp_customer_addrespjson',  methods: ['GET', 'POST'])]
    public function addRespStructjson(
        Request $request,
        Customer $customer,
        CustomerRepository $customerRepository,
        EmployedRepository $employedRepository,
        PropertyRepository $propertyRepository,
        TransactionRepository $transactionRepository,
        CustomerChoiceRepository $customerChoiceRepository,
        EntityManagerInterface $em,
    )
    {
        $user = $this->getUser()->getId();
        $employed = $employedRepository->find($user);

        $customer_resp = new Customer();
        $form = $this->createForm(CustomerRespType::class, $customer_resp, [
            'action'=> $this->generateUrl('op_gestapp_customer_addrespjson', [
                'id' =>  $customer->getId()
            ]),
            'method'=>'POST',
            'attr' => [
                'id' => 'AddRespStructure'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $customerChoice = $customerChoiceRepository->find(3);
            // Contruction de la référence pour chaque propriété
            $date = new \DateTime();
            $refCustomer = $date->format('Y').'/'.$date->format('m').'-'.substr($form->get('firstName')->getData(), 0,3 ).substr($form->get('lastName')->getData(), 0,3 );
            $customer_resp->setRefCustomer($refCustomer);
            $customer_resp->setTypeClient('dirigeant');
            $customer_resp->setRefEmployed($employed);
            $customer_resp->setCustomerChoice($customerChoice);
            // Ajout en BDD du nouveau client
            $customerRepository->add($customer_resp);
            // incrémentation du repsonsable dans la fiche société
            $customer->addResponsable($customer_resp);
            $customer->setFinished(1);
            $em->flush();

            return $this->json([
                'code'=> 200,
                'message' => "Le responsable a été correctement à la fiche.",
                'listeResp' => $this->renderView('gestapp/customer/include/liste_respcustomer.html.twig', [
                    'customer' =>  $customer,
                ])
            ], 200);
        }

        return $this->render('gestapp/customer/include/addresp.html.twig', [
            'customer' => $customer_resp,
            'form' => $form,
        ]);
    }

    #[Route('/addcustomer/{type}/{option}', name: 'op_gestapp_customer_addcustomer',  methods: ['GET', 'POST'])]
    public function addCustomer(
        Request $request,
        CustomerRepository $customerRepository,
        EmployedRepository $employedRepository,
        PropertyRepository $propertyRepository,
        TransactionRepository $transactionRepository,
        CustomerChoiceRepository $customerChoiceRepository,
        $idproperty
    )
    {
        $user = $this->getUser()->getId();
        $employed = $employedRepository->find($user);
        $property = $propertyRepository->find($idproperty);
        $customerChoice = $customerChoiceRepository->find(1);

        $customer = new Customer();
        $form = $this->createForm(Customer2Type::class, $customer, [
            'action'=> $this->generateUrl('op_gestapp_customer_addcustomerjson', [
                'idproperty' => $idproperty
            ]),
            'method' => 'POST'
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Contruction de la référence pour chaque propriété
            $date = new \DateTime();
            $refCustomer = $date->format('Y').'/'.$date->format('m').'-'.substr($form->get('firstName')->getData(), 0,3 ).substr($form->get('lastName')->getData(), 0,3 );
            $customer->setRefCustomer($refCustomer);
            $customer->setRefEmployed($employed);
            $customer->setCustomerChoice($customerChoice);
            $customer->addProperty($property);

            // Ajout en BDD du nouveau client
            $customerRepository->add($customer);

            // liste tous les clients attachés à leur propriété
            $customers = $customerRepository->listbyproperty($property);

            return $this->json([
                'code'=> 200,
                'message' => "Le vendeur a été correctement ajouté.",
                'liste' => $this->renderView('gestapp/customer/_listecustomers.html.twig', [
                    'customers' => $customers,
                    'idproperty' => $idproperty
                ])
            ], 200);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $customerRepository->add($customer);
            return $this->json([
                'code'=> 200,
                'message' => "Le vendeur a été correctement ajouté."
            ], 200);
        }

        return $this->render('gestapp/customer/add.html.twig', [
            'customer' => $customer,
            'form' => $form,
        ]);
    }

    // Le Client possède un lien avec un bien immobilier (soit acquéreur soit vendeur)
    #[Route('/haslink/{customer}', name: 'op_gestapp_customer_haslink',  methods: ['GET', 'POST'])]
    public function haslink(Customer $customer)
    {
        $haslink = false;

        if($customer->getProperties()->count() > 0 || $customer->getTransactions()->count() > 0){
            $haslink = true;

            return $this->json([
                'code'=> 200,
                'haslink' => $haslink,
            ], 200);
        }

        return $this->json([
            'code'=> 200,
            'haslink' => $haslink,
        ], 200);
    }

    #[Route('/{id}', name: 'op_gestapp_customer_show', methods: ['GET'])]
    public function show(Customer $customer): Response
    {
        return $this->render('gestapp/customer/show.html.twig', [
            'customer' => $customer,
        ]);
    }

    #[Route('/{id}/edit', name: 'op_gestapp_customer_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Customer $customer, CustomerRepository $customerRepository): Response
    {
        $form = $this->createForm(CustomerType::class, $customer, [
            'action' => $this->generateUrl('op_gestapp_customer_edit', [
                'id' => $customer->getId()
            ]),
            'method' => 'POST',
            'attr'=> [
                'id' => 'formCustomer_edit'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if($form->isValid()){
                $tclient = $customer->getTypeClient();

                if($tclient == 'professionnel'){                    // BOUCLE SUR TypeClient Professionnel
                    $path_pro = $this->getParameter('customer_ci_directory').'/'.$customer->getSlugStructure().'_'.$customer->getId();
                    if(is_dir($path_pro)){                          // On teste le répertoire dossier professionnel
                        // intégration de l'extrait Kbis puisque Professionnel
                        $kbis = $form->get('kbisfilename')->getData();
                        $kbisFilename = $customer->getKbisfilename();
                        if($kbis) {
                            if ($kbisFilename) {
                                $pathheader = $path_pro. '/' .$kbisFilename;
                                // On vérifie si l'image existe
                                if (file_exists($pathheader)) {
                                    unlink($pathheader);
                                }
                            }
                            $newFilename = 'kbis-'.$customer->getSlugStructure().'.'.$kbis->guessExtension();
                            try {
                                $kbis->move(
                                    $path_pro. '/',
                                    $newFilename
                                );
                            } catch (FileException $e) {
                                // ... handle exception if something happens during file upload
                            }
                            $customer->setKbisfilename($newFilename);
                        }
                    }
                    else{                                           // Le dossier pro n'existe pas.
                        $path_part = $this->getParameter('customer_ci_directory').'/'.$customer->getSlug().'_'.$customer->getId();
                        if(is_dir($path_part)){                     // Il existe un dossier un nom du client | configuration initiale
                            rename($path_part, $path_pro);
                            mkdir($path_pro."/", 0775, true);
                            $kbis = $form->get('kbisfilename')->getData();
                            $kbisFilename = $customer->getKbisfilename();
                            if($kbis) {
                                if ($kbisFilename) {
                                    $pathheader = $path_pro. '/' .$kbisFilename;
                                    // On vérifie si l'image existe
                                    if (file_exists($pathheader)) {
                                        unlink($pathheader);
                                    }
                                }
                                $newFilename = 'kbis-'.$customer->getSlugStructure().'.'.$kbis->guessExtension();
                                try {
                                    $kbis->move(
                                        $path_pro. '/',
                                        $newFilename
                                    );
                                } catch (FileException $e) {
                                    // ... handle exception if something happens during file upload
                                }
                                $customer->setKbisfilename($newFilename);
                            }
                        }else{                                      // Pas de dossier actuellement créé
                            $kbis = $form->get('kbisfilename')->getData();
                            $kbisFilename = $customer->getKbisfilename();
                            if($kbis) {
                                if ($kbisFilename) {
                                    $pathheader = $path_pro. '/' .$kbisFilename;
                                    // On vérifie si l'image existe
                                    if (file_exists($pathheader)) {
                                        unlink($pathheader);
                                    }
                                }
                                $newFilename = 'kbis-'.$customer->getSlugStructure().'.'.$kbis->guessExtension();
                                try {
                                    if(is_dir($path_pro)){
                                        $kbis->move(
                                            $path_pro. '/',
                                            $newFilename
                                        );
                                    }else{
                                        mkdir($path_pro."/", 0775, true);
                                        $kbis->move(
                                            $path_pro. '/',
                                            $newFilename
                                        );
                                    }

                                } catch (FileException $e) {
                                    // ... handle exception if something happens during file upload
                                }
                                $customer->setKbisfilename($newFilename);
                            }
                        }
                    }
                }
                else{
                    // partie ajout CI
                    $ci = $form->get('cifilename')->getData();
                    $ciFilename = $customer->getCifilename();
                    if($ci) {
                        $path_part = $this->getParameter('customer_ci_directory').'/'.$customer->getSlug().'_'.$customer->getId();
                        if ($ciFilename) {
                            $pathheader = $path_part. '/' .$ciFilename;
                            // On vérifie si l'image existe
                            if (file_exists($pathheader)) {
                                unlink($pathheader);
                            }
                        }
                        $newFilename = 'ci-'.$customer->getSlug().'.'.$ci->guessExtension();
                        try {
                            if(is_dir($path_part)){
                                $ci->move(
                                    $path_part. '/',
                                    $newFilename
                                );
                            }else{
                                mkdir($path_part."/", 0775, true);
                                $ci->move(
                                    $path_part. '/',
                                    $newFilename
                                );
                            }

                        } catch (FileException $e) {
                            // ... handle exception if something happens during file upload
                        }
                        $customer->setCifilename($newFilename);
                    }
                }

                $customer->setFinished(1);
                $customerRepository->add($customer);

                return $this->json([
                    'code'=> 200,
                    'message' => 'Mise à jour réussie',
                ],200);
            }
        }

        if ($request->isXmlHttpRequest() || in_array('application/json', $request->getAcceptableContentTypes())) {
            $view = $this->renderView('gestapp/customer/_form.html.twig', [
                'customer' => $customer,
                'form' => $form
            ]);

            return $this->json([
                'code' => 422,
                'message' => 'Le formulaire présente une ou des erreurs.<br><span class="mt-1 mb-1 fw-semibold text-warning">'. implode('<br>', $this->getFormErrors($form)). '</span>',
                'formView' => $view
            ],200);
        }

        return $this->render('gestapp/customer/edit.html.twig', [
            'customer' => $customer,
            'form' => $form,
        ]);
    }

    #[Route('/getformcustomer/{id}', name: 'op_gestapp_customer_getform', methods: ['GET'])]
    public function getFormCustomer(Customer $customer,Request $request)
    {
        $form = $this->createForm(Customer2Type::class, $customer, [
            'action'=> $this->generateUrl('op_gestapp_customer_getform', ['id'=> $customer->getId()]),
            'method'=>'POST',
            'attr' => ['class'=>'formEditCustomer']
        ]);

        $form->handleRequest($request);
        $view = $this->render('gestapp/customer/_form2.html.twig', [
            'customer' => $customer,
            'form' => $form
        ]);
        //dd($view->getContent());
        return $this->json([
            'code'=> 200,
            'form' => $view->getContent()
        ], 200);
    }

    #[Route('/editcustomerjson/{id}/{idproperty}', name: 'op_gestapp_customer_editcustomerjson',  methods: ['GET', 'POST'])]
    public function editCustomerJson(
        Request $request,
        Customer $customer,
        $idproperty,
        CustomerRepository $customerRepository,
        SluggerInterface $slugger,
    )
    {
        $form = $this->createForm(CustomerType::class, $customer, [
            'action'=> $this->generateUrl('op_gestapp_customer_editcustomerjson', [
                'id'=> $customer->getId(),
                'idproperty' => $idproperty
            ]),
            'method'=>'POST',
            'attr'=> [
                'id' => 'formCustomer_edit'
            ]
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            if($form->isValid()){
                $customers = $customerRepository->listbyproperty($idproperty);

                $tclient = $customer->getTypeClient();
                $slugStructure = $customer->getSlugStructure();
                if(!$slugStructure){
                    $nameStructure = $form->get('nameStructure')->getData();
                    $slugStructure = $slugger->slug($nameStructure)->lower();
                }

                if($tclient == 'professionnel'){                    // BOUCLE SUR TypeClient Professionnel
                    $path_pro = $this->getParameter('customer_ci_directory').'/'.$slugStructure.'_'.$customer->getId();
                    if(is_dir($path_pro)){                          // On teste le répertoire dossier professionnel
                        // intégration de l'extrait Kbis puisque Professionnel
                        $kbis = $form->get('kbisfilename')->getData();

                        $kbisFilename = $customer->getKbisfilename();
                        if($kbis) {
                            if ($kbisFilename) {
                                $pathheader = $path_pro. '/' .$kbisFilename;
                                // On vérifie si l'image existe
                                if (file_exists($pathheader)) {
                                    unlink($pathheader);
                                }
                            }
                            $newFilename = 'kbis-'.$slugStructure.'.'.$kbis->guessExtension();
                            try {
                                $kbis->move(
                                    $path_pro. '/',
                                    $newFilename
                                );
                            } catch (FileException $e) {
                                // ... handle exception if something happens during file upload
                            }
                            $customer->setKbisfilename($newFilename);
                        }
                    }
                    else{                                           // Le dossier pro n'existe pas.
                        $path_part = $this->getParameter('customer_ci_directory').'/'.$customer->getSlug().'_'.$customer->getId();
                        if(is_dir($path_part)){                     // Il existe un dossier un nom du client | configuration initiale
                            rename($path_part, $path_pro);
                            mkdir($path_pro."/", 0775, true);
                            $kbis = $form->get('kbisfilename')->getData();
                            $kbisFilename = $customer->getKbisfilename();
                            if($kbis) {
                                if ($kbisFilename) {
                                    $pathheader = $path_pro. '/' .$kbisFilename;
                                    // On vérifie si l'image existe
                                    if (file_exists($pathheader)) {
                                        unlink($pathheader);
                                    }
                                }
                                $newFilename = 'kbis-'.$slugStructure.'.'.$kbis->guessExtension();
                                try {
                                    $kbis->move(
                                        $path_pro. '/',
                                        $newFilename
                                    );
                                } catch (FileException $e) {
                                    // ... handle exception if something happens during file upload
                                }
                                $customer->setKbisfilename($newFilename);
                            }
                        }else{                                      // Pas de dossier actuellement créé
                            $kbis = $form->get('kbisfilename')->getData();
                            $kbisFilename = $customer->getKbisfilename();
                            if($kbis) {
                                if ($kbisFilename) {
                                    $pathheader = $path_pro. '/' .$kbisFilename;
                                    // On vérifie si l'image existe
                                    if (file_exists($pathheader)) {
                                        unlink($pathheader);
                                    }
                                }
                                $newFilename = 'kbis-'.$slugStructure.'.'.$kbis->guessExtension();
                                try {
                                    if(is_dir($path_pro)){
                                        $kbis->move(
                                            $path_pro. '/',
                                            $newFilename
                                        );
                                    }else{
                                        mkdir($path_pro."/", 0775, true);
                                        $kbis->move(
                                            $path_pro. '/',
                                            $newFilename
                                        );
                                    }

                                } catch (FileException $e) {
                                    // ... handle exception if something happens during file upload
                                }
                                $customer->setKbisfilename($newFilename);
                            }
                        }
                    }
                }
                else{
                    // partie ajout CI
                    $ci = $form->get('cifilename')->getData();
                    $firstname = $form->get('firstName')->getData();
                    $lastname = $form->get('lastName')->getData();
                    $maidenname = $form->get('maidenName')->getData();
                    if($maidenname){
                        $slugCustomer = $slugger->slug($firstname.'-'.$maidenname)->lower();
                    }else{
                        $slugCustomer = $slugger->slug($firstname.'-'.$lastname)->lower();
                    }

                    $ciFilename = $customer->getCifilename();
                    if($ci) {
                        $path_part = $this->getParameter('customer_ci_directory').'/'.$slugCustomer.'_'.$customer->getId();
                        if ($ciFilename) {
                            $pathheader = $path_part. '/' .$ciFilename;
                            // On vérifie si l'image existe
                            if (file_exists($pathheader)) {
                                unlink($pathheader);
                            }
                        }
                        $newFilename = 'ci-'.$slugCustomer.'.'.$ci->guessExtension();
                        try {
                            if(is_dir($path_part)){
                                $ci->move(
                                    $path_part. '/',
                                    $newFilename
                                );
                            }else{
                                mkdir($path_part."/", 0775, true);
                                $ci->move(
                                    $path_part. '/',
                                    $newFilename
                                );
                            }

                        } catch (FileException $e) {
                            // ... handle exception if something happens during file upload
                        }
                        $customer->setCifilename($newFilename);
                    }
                }

                $customer->setFinished(1);
                $customerRepository->add($customer);

                return $this->json([
                    'code'=> 200,
                    'message' => "Le vendeur a été correctement modifié.",
                    'liste' => $this->renderView('gestapp/customer/include/_listecustomers.html.twig', [
                        'customers' => $customers,
                        'idproperty' => $idproperty
                    ])
                ], 200);
            }
            $view = $this->renderView('gestapp/customer/_form2.html.twig', [
                'customer' => $customer,
                'form' => $form
            ]);

            return $this->json([
                'code' => 422,
                'message' => 'Le formulaire présente une ou des erreurs.<br><span class="mt-1 mb-1 fw-semibold text-warning">'. implode(', ', $this->getFormErrors($form)). '</span><br>A vous de corriger celles-ci',
                'formView' => $view,
                'deleteUrl' => $this->generateUrl('op_gestapp_customer_del', [
                    'id' => $customer->getId()
                ])
            ],200);
        }

        $customers = $customerRepository->listbyproperty($idproperty);

        // Affichage du formulaire de modification du client
        $view = $this->render('gestapp/customer/_form2.html.twig', [
            'customer' => $customer,
            'form' => $form
        ]);

        return $this->json([
            'code' => 200,
            'message' => 'Modifier les informations du Client',
            'formView' => $view->getContent()
        ],200);
    }

    #[Route('/{id}', name: 'op_gestapp_customer_delete', methods: ['POST'])]
    public function delete(Request $request, Customer $customer, CustomerRepository $customerRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$customer->getId(), $request->request->get('_token'))) {
            $customerRepository->remove($customer);
        }

        return $this->redirectToRoute('op_gestapp_customer_index', [], Response::HTTP_SEE_OTHER);
    }

    // Suppression d'un client depuis la page index "Client"
    #[Route('/del/{id}', name: 'op_gestapp_customer_del', methods: ['POST'])]
    public function del(Request $request, Customer $customer, CustomerRepository $customerRepository, PropertyRepository $propertyRepository, PaginatorInterface $paginator): Response
    {
        $hasAccess = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        $properties = $customer->getProperties();
        if($properties){
            foreach ($properties as $property){
                $property->removeCustomer($customer);
            }
        }
        $customerRepository->remove($customer);

        if($hasAccess == true){
            // on liste tous les clients quelques soit les utilisateurs
            $data = $customerRepository->findAllCustomer();

            $customers = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
        }else{
            $data = $customerRepository->findAllCustomerByEmployed(['refEmployed' => $user]);
            $customers = $paginator->paginate(
                $data,
                $request->query->getInt('page', 1),
                10
            );
        }

        return $this->json([
            'code'=> 200,
            'message' => "Le client a été correctement supprimée de l'application.",
            'liste' => $this->renderView('gestapp/customer/include/_list.html.twig', [
                'customers' => $customers
            ])
        ], 200);
    }

    #[Route('/{id}/delonproperty/{idproperty}', name: 'op_gestapp_customer_del_onproperty', methods: ['POST'])]
    public function delOnProperty(Customer $customer, $idproperty, PropertyRepository $propertyRepository,CustomerRepository $customerRepository)
    {
        // suprression du client vendeur sur le bien
        $property = $propertyRepository->find($idproperty);
        $property->removeCustomer($customer);
        $propertyRepository->add($property);

        // Récupération de la liste de teous les client sur le bien
        $customers = $customerRepository->listbyproperty($property);

        return $this->json([
            'code'=> 200,
            'message' => "Le vendeur a été correctement retiré de ce bien.",
            'liste' => $this->renderView('gestapp/customer/include/_listecustomers.html.twig', [
                'customers' => $customers,
                'idproperty' => $idproperty,
            ])
        ], 200);

    }

    #[Route('/{id}/delresponsable/{idFiche}', name: 'op_gestapp_customer_delresponsable', methods: ['POST'])]
    public function delResponsable(Customer $customer, $idFiche, CustomerRepository $customerRepository, EntityManagerInterface $em)
    {
        $fiche = $customerRepository->find($idFiche);
        $fiche->removeResponsable($customer);

        $em->remove($customer);
        $em->flush();

        return $this->json([
            'code'=> 200,
            'message' => 'Suppression d\'un responsable',
            'listeResp' => $this->renderView('gestapp/customer/include/liste_respcustomer.html.twig', [
                'customer' => $fiche,
            ])
        ], 200);
    }

    #[Route('/{id}/delontransaction', name: 'op_gestapp_customer_delontransaction', methods: ['POST'])]
    public function delOnTransaction(Customer $customer, CustomerRepository $customerRepository, EntityManagerInterface $em)
    {
        $transactions = $customer->getTransactions();
        if($transactions){
            foreach ($transactions as $transaction){
                $transaction->removeCustomer($customer);
            }
        }
        $customerRepository->remove($customer);

        return $this->json([
            'code' => 200,
            'message' => "L'acheteur a été retiré de ce dossier d'affaire.",
        ], 200);
    }

}
