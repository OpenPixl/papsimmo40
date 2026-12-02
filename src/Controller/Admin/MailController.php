<?php

namespace App\Controller\Admin;

use Psr\Log\LoggerInterface;
use App\Entity\Admin\Contact;
use App\Form\Admin\ContactSupportType;
use App\Repository\Admin\ContactRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MailController extends AbstractController
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[Route('/admin/mail', name: 'app_admin_mail')]
    public function index(): Response
    {
        return $this->render('admin/mail/index.html.twig', [
            'controller_name' => 'MailController',
        ]);
    }

    #[Route('/admin/mail/AskPropertyInfo', name: 'op_admin_mail_AskPropertyInfo')]
    public function AskPropertyInfo(): Response
    {
        return $this->render('admin/mail/index.html.twig', [
            'controller_name' => 'MailController',
        ]);
    }

    #[Route('/admin/mail/contactsupport', name: 'op_admin_mail_contactsupport')]
    public function contactsupport(Request $request, ContactRepository $contactRepository, MailerInterface $mailer): Response
    {
        $user = $this->getUser();
        $contact = new Contact();
        $form = $this->createForm(ContactSupportType::class, $contact,[
            'method' => 'POST',
            'action' => $this->generateUrl('op_admin_mail_contactsupport')
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $contact->setName($user->getFirstName().' '.$user->getLastName());
            $contact->setEmail($user->getEmail());
            $contact->setPhoneHome($user->getHome());
            $contact->setPhoneGsm($user->getGsm());
            $contact->setContactBy('email');
            $contactRepository->add($contact, true);

            $email = (new Email())
                ->from($contact->getEmail())
                ->to('xavier.burke@openpixl.fr')
                //->cc('cc@example.com')
                //->bcc('bcc@example.com')
                //->replyTo('fabien@example.com')
                //->priority(Email::PRIORITY_HIGH)
                ->subject('[PAPs Immo] : Nouvelle demande de support')
                ->text($contact->getContent());

            try {
                $mailer->send($email);
            } catch (TransportExceptionInterface $e) {
                // Échec d'envoi : on journalise l'erreur et on prévient l'utilisateur
                $this->logger->error('Échec d\'envoi d\'email : '.$e->getMessage(), ['exception' => $e]);
                $this->addFlash('danger', "L'email n'a pas pu être envoyé. Veuillez réessayer ou contacter l'administrateur.");
            }

            return $this->redirectToRoute('op_admin_dashboard_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/mail/support.html.twig', [
            'contact' => $contact,
            'form' => $form,
        ]);
    }
}
