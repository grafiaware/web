<?php
declare(strict_types=1);

namespace Test\Unit\Replace;

use Pes\Http\Helper\UriInfoInterface;
use Pes\Http\Request;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Red\Model\Dao\MenuItemDaoInterface;
use Replace\Replace;
use Status\Model\Entity\Presentation;

/**
 * Transform skládá href="#kotva" z last GET, protože cascade request má jinou URI než stránka v prohlížeči.
 */
final class ReplaceRsUrlsInHrefTest extends TestCase
{
    public function testFragmentHrefUsesLastGetNotCascadeRequestPath(): void
    {
        // Cascade request má URI fragmentu; Transform musí vzít last GET stránky v prohlížeči.
        $html = '<a class="item" href="#kontakty">kotva</a>';
        $this->replace($html, '/web/v1/page/item/abc');

        $this->assertSame(
            '<a class="item" href="/web/v1/page/item/abc#kontakty">kotva</a>',
            $html
        );
    }

    public function testFragmentHrefOnHomeUsesLastGetRoot(): void
    {
        $html = '<a href="#kontakty">kotva</a>';
        $this->replace($html, '/');

        $this->assertSame('<a href="/#kontakty">kotva</a>', $html);
    }

    public function testHrefWithPathAndAnchorKeepsPath(): void
    {
        $html = '<a href="web/v1/page/item/abc#kontakty">kotva</a>';
        $this->replace($html, '/');

        $this->assertSame('<a href="/web/v1/page/item/abc#kontakty">kotva</a>', $html);
    }

    private function replace(string &$html, string $lastGet): void
    {
        $uriInfo = $this->createStub(UriInfoInterface::class);
        $uriInfo->method('getSubdomainPath')->willReturn('/');

        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturnCallback(
            static fn(string $name) => $name === Request::URI_INFO_ATTRIBUTE_NAME ? $uriInfo : null
        );

        $presentation = new Presentation();
        $presentation->setLanguageCode('cs');
        $presentation->setLastGetResourcePath($lastGet);

        (new Replace())->replaceRsUrlsInHref(
            $request,
            $html,
            'list',
            $this->createStub(MenuItemDaoInterface::class),
            $presentation
        );
    }
}
