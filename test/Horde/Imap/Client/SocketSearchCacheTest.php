<?php
/**
 * Tests for cached search results.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketSearchCacheTest extends \PHPUnit\Framework\TestCase
{
    /** @var Horde_Imap_Client_Stub_Connection */
    private $connection;

    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Stub/Cache.php';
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

    /**
     * The server doesn't have to announce the new HIGHESTMODSEQ in the
     * response to the command that removes the messages.
     */
    public function testRemovedMessageIsNotInCachedResult()
    {
        $socket = $this->createSocket(array(
            '* ENABLED CONDSTORE QRESYNC',
            '3 OK Enabled.',
            '* 2 EXISTS',
            '* OK [UIDVALIDITY 1] UIDs valid',
            '* OK [UIDNEXT 3] Predicted next UID',
            '* OK [HIGHESTMODSEQ 10] Highest',
            '4 OK [READ-WRITE] Select completed.',
            '* SEARCH 1 2',
            '5 OK Search completed.',
            '* VANISHED 1',
            '6 OK Expunge completed.',
            '* SEARCH 2',
            '7 OK Search completed.'
        ), array(
            'cache' => array(
                'backend' => new Horde_Imap_Client_Cache_Backend_Cache(array(
                    'cacheob' => new Horde_Imap_Client_Stub_Cache()
                ))
            )
        ));
        $query = new Horde_Imap_Client_Search_Query();
        $query->flag(Horde_Imap_Client::FLAG_SEEN);

        $this->assertSame(array(1, 2), $socket->search('INBOX', $query)['match']->ids);
        $socket->expunge('INBOX', array('ids' => new Horde_Imap_Client_Ids(1)));
        $this->assertSame(array(2), $socket->search('INBOX', $query)['match']->ids);
    }

    private function createSocket(array $responses, array $params = array())
    {
        $this->connection = new Horde_Imap_Client_Stub_Connection(array_merge(array(
            '* CAPABILITY IMAP4rev1 CONDSTORE ENABLE QRESYNC UIDPLUS',
            '1 OK Capability completed.',
            '2 OK [CAPABILITY IMAP4rev1 CONDSTORE ENABLE QRESYNC UIDPLUS] Logged in.'
        ), $responses), true);
        $socket = new Horde_Imap_Client_Stub_Socket(array_merge(array(
            'password' => 'pass',
            'username' => 'user'
        ), $params));
        $socket->setConnection($this->connection);

        return $socket;
    }
}
