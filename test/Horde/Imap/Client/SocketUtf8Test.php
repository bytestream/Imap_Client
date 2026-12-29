<?php
/**
 * Tests for commands on servers with UTF8=ACCEPT.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketUtf8Test extends \PHPUnit\Framework\TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Stub/Connection.php';
        require_once __DIR__ . '/Stub/Socket.php';
    }

    public function testStringWithLineBreakIsSentAsLiteral()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1 ENABLE UTF8=ACCEPT',
            '1 OK Capability completed.',
            '2 OK [CAPABILITY IMAP4rev1 ENABLE UTF8=ACCEPT] Logged in.',
            '* ENABLED UTF8=ACCEPT',
            '3 OK Enabled.',
            '* 1 EXISTS',
            '4 OK [READ-ONLY] Examine completed.',
            '+ OK',
            '* SEARCH 1',
            '5 OK Search completed.'
        ));
        $socket = new Horde_Imap_Client_Stub_Socket(array(
            'password' => 'pass',
            'username' => 'user'
        ));
        $socket->setConnection($connection);
        $query = new Horde_Imap_Client_Search_Query();
        $query->text("foo\r\nbar", true);

        $socket->search('INBOX', $query);

        $this->assertSame(
            array('5 UID SEARCH BODY {8}', "foo\r\nbar"),
            array_slice($connection->written, -2)
        );
    }
}
