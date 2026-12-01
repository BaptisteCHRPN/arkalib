<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\LegalNoticeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La page publique des mentions légales : elle n'existe que si l'exploitant
 * a rédigé un texte, et ce texte ne peut pas injecter de HTML.
 */
final class LegalNoticePageTest extends WebTestCase
{
    use LegalNoticeTrait;

    private const URL = '/mentions-legales';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testNothingWrittenMeansNoPage(): void
    {
        $this->client->request('GET', self::URL);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testAnEmptyTextMeansNoPageEither(): void
    {
        $this->publishLegalNotice("  \n ");

        $this->client->request('GET', self::URL);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testTheOldAddressRedirectsPermanently(): void
    {
        $this->client->request('GET', '/legals');

        $this->assertResponseRedirects(self::URL, 301);
    }

    public function testTheMarkdownIsRendered(): void
    {
        $this->publishLegalNotice("## Éditeur\n\n**Association Les Lilas**, 3 rue des Fleurs");

        $this->client->request('GET', self::URL);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('main h1', 'Mentions légales');
        $this->assertSelectorCount(1, 'h1');
        $this->assertSelectorTextSame('.legal-notice h2', 'Éditeur');
        $this->assertSelectorTextSame('.legal-notice strong', 'Association Les Lilas');
        $this->assertSelectorTextContains('main', 'Dernière mise à jour : le');
    }

    /** Le texte vient d'un administrateur mais s'affiche à tout visiteur. */
    public function testRawHtmlAndUnsafeLinksAreNeutralised(): void
    {
        $this->publishLegalNotice("<script>alert('x')</script>\n\n[piège](javascript:alert(1))");

        $this->client->request('GET', self::URL);

        $this->assertSelectorNotExists('.legal-notice script');
        $this->assertSelectorTextContains('.legal-notice', "<script>alert('x')</script>");
        $this->assertSelectorNotExists('.legal-notice a[href^="javascript"]');
    }

    /** Connecté, la page prend la mise en page membre, qui ne pose pas de <h1>. */
    public function testAConnectedMemberGetsTheMemberLayoutWithOneTitle(): void
    {
        $this->publishLegalNotice();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())
            ->setEmail('membre@example.com')
            ->setPassword('not-checked-by-loginUser')
            ->setFirstname('Test')
            ->setIsVerified(true);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', self::URL);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main .app-footer');
        $this->assertSelectorCount(1, 'h1');
        $this->assertSelectorTextSame('main h1', 'Mentions légales');
    }

    public function testFootersLinkToThePageOnlyOnceItIsPublished(): void
    {
        $this->client->request('GET', '/login');
        $this->assertSelectorNotExists('.auth-footer a[href="' . self::URL . '"]');

        $this->publishLegalNotice();

        $this->client->request('GET', '/login');
        $this->assertSelectorExists('.auth-footer a[href="' . self::URL . '"]');
    }
}
