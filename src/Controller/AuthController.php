<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class AuthController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_market');
        }

        return $this->render('auth/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_market');
        }

        $error = null;
        $username = '';

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('register', (string) $request->request->get('_csrf_token'))) {
                $error = 'Неверный CSRF-токен. Обновите страницу и попробуйте снова.';
            } else {
                $username = trim((string) $request->request->get('username', ''));
                $plainPassword = (string) $request->request->get('password', '');

                if (mb_strlen($username) < 3 || mb_strlen($username) > 32) {
                    $error = 'Логин должен быть от 3 до 32 символов.';
                } elseif (preg_match('/^[a-zA-Z0-9_.-]+$/', $username) !== 1) {
                    $error = 'Логин может содержать только латинские буквы, цифры и символы _ . -';
                } elseif (mb_strlen($plainPassword) < 6) {
                    $error = 'Пароль должен быть не короче 6 символов.';
                } elseif ($em->getRepository(User::class)->findOneBy(['username' => $username]) !== null) {
                    $error = 'Такой логин уже занят.';
                } else {
                    $user = new User();
                    $user->setUsername($username);
                    $user->setBalance('5000.00');
                    $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));

                    $em->persist($user);
                    $em->flush();

                    $this->addFlash('success', 'Аккаунт создан! Войдите под своим логином.');

                    return $this->redirectToRoute('app_login');
                }
            }
        }

        return $this->render('auth/register.html.twig', [
            'username' => $username,
            'error' => $error,
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new \LogicException('Перехватывается firewall logout в security.yaml.');
    }
}