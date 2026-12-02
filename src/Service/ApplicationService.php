<?php

namespace App\Service;

use App\Repository\Admin\ApplicationRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class ApplicationService{

    public function __construct(
        public ApplicationRepository $applicationRepository,
        #[Autowire('%env(PWA_URL)%')] private string $pwaUrl,
    ){}

    /** URL de base de la PWA AppliPAPs, selon l'environnement (PWA_URL) */
    public function getPwaBaseUrl(): string
    {
        return rtrim($this->pwaUrl, '/');
    }

    public function getWebappUrl(){
        $application = $this->applicationRepository->findOneBy([], ['id' => 'DESC']);
        $urlWebapp = $application->getUrlAppli();
        return $urlWebapp;
    }

    public function getWebappHost(){
        $application = $this->applicationRepository->findOneBy([], ['id' => 'DESC']);
        $urlWebhost = $application->getHostAppli();
        return $urlWebhost;
    }

    public function getPwaUrl(){
        $application = $this->applicationRepository->findOneBy([], ['id' => 'DESC']);
        $urlPwaapp = $application->getUrlPwa();
        return $urlPwaapp;
    }

    public function getPwaHost(){
        $application = $this->applicationRepository->findOneBy([], ['id' => 'DESC']);
        $urlPwahost = $application->getHostPwa();
        return $urlPwahost;
    }

}