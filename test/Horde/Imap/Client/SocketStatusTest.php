<?php
/**
 * Tests for the status of a selected mailbox if the server left data out.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketStatusTest extends \PHPUnit\Framework\TestCase
{
    /** @var Horde_Imap_Client_Stub_Connection */
    private $connection;

    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Stub/Connection.php';
        require_once __DIR__ . '/Stub/Socket.php';
    }

    /**
     * Disconnects the client, so that it doesn't log out when it is freed.
     */
    public function tearDown(): void
    {
        $this->connection->close();
        parent::tearDown();
    }

    public function testMissingMessageCountIsRequested()
    {
        $socket = $this->createSocket(array(
            '* OK [UIDVALIDITY 1] UIDs valid',
            '3 OK [READ-ONLY] Examine completed.',
            '* STATUS INBOX (MESSAGES 3)',
            '4 OK Status completed.'
        ));
        $socket->openMailbox('INBOX', Horde_Imap_Client::OPEN_READONLY);

        $this->assertSame(
            array('messages' => 3),
            $socket->status('INBOX', Horde_Imap_Client::STATUS_MESSAGES)
        );
        $this->assertSame('4 STATUS INBOX (MESSAGES)', end($this->connection->written));
    }

    /**
     * Another client can delete the messages before the FETCH.
     */
    public function testUidNextIsRequestedIfFetchReturnsNoMessage()
    {
        $socket = $this->createSocket(array(
            '* 1 EXISTS',
            '* OK [UIDVALIDITY 1] UIDs valid',
            '3 OK [READ-ONLY] Examine completed.',
            '* STATUS INBOX (UIDNEXT 5)',
            '4 OK Status completed.'
        ));
        $socket->fetch_results = new Horde_Imap_Client_Fetch_Results();
        $socket->openMailbox('INBOX', Horde_Imap_Client::OPEN_READONLY);

        $this->assertSame(
            array('uidnext' => 5),
            $socket->status('INBOX', Horde_Imap_Client::STATUS_UIDNEXT_FORCE)
        );
    }

    public function testSearchWithoutMessageCount()
    {
        $socket = $this->createSocket(array(
            '* OK [UIDVALIDITY 1] UIDs valid',
            '3 OK [READ-ONLY] Examine completed.',
            '4 OK Status completed.'
        ));
        $socket->openMailbox('INBOX', Horde_Imap_Client::OPEN_READONLY);

        $result = $socket->search('INBOX', null, array(
            'results' => array(Horde_Imap_Client::SEARCH_RESULTS_COUNT)
        ));

        $this->assertSame(0, $result['count']);
    }

    private function createSocket(array $responses, array $params = array())
    {
        $this->connection = new Horde_Imap_Client_Stub_Connection(array_merge(array(
            '* CAPABILITY IMAP4rev1',
            '1 OK Capability completed.',
            '2 OK [CAPABILITY IMAP4rev1] Logged in.'
        ), $responses), true);
        $socket = new Horde_Imap_Client_Stub_Socket(array_merge(array(
            'password' => 'pass',
            'username' => 'user'
        ), $params));
        $socket->setConnection($this->connection);

        return $socket;
    }
}
