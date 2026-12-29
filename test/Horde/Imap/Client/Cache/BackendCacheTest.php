<?php
/**
 * Tests for what the Horde_Cache driver stores between requests.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Cache_BackendCacheTest extends \PHPUnit\Framework\TestCase
{
    const UIDVALIDITY = 1;

    /** @var Horde_Imap_Client_Stub_Cache */
    private $cache;

    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../Stub/Cache.php';
        $this->cache = new Horde_Imap_Client_Stub_Cache();
    }

    public function testMessagesAreKeptBetweenRequests()
    {
        $this->store(array(1 => 'a', 2 => 'b', 3 => 'c', 4 => 'd', 5 => 'e'));
        $this->store(array(6 => 'f'));

        $this->assertSame(
            array(1, 2, 3, 4, 5, 6),
            $this->createBackend()->getCachedUids('foo', self::UIDVALIDITY)
        );
    }

    /**
     * Requests running at the same time can save a slicemap with messages
     * that aren't in the saved slice.
     */
    public function testMessageMissingInSliceIsRemovedFromSlicemap()
    {
        $this->store(array(1 => 'a'));
        $slice = $this->cache->get($this->getCacheId(0), 0);
        $this->store(array(2 => 'b'));
        $this->cache->set($this->getCacheId(0), $slice, 0);

        $this->store(array(3 => 'c'));

        $this->assertSame(
            array(1, 3),
            $this->createBackend()->getCachedUids('foo', self::UIDVALIDITY)
        );
    }

    private function store(array $subjects)
    {
        $backend = $this->createBackend();
        $backend->set('foo', array_map(function ($subject) {
            return array('subject' => $subject);
        }, $subjects), self::UIDVALIDITY);
        $backend->save();
    }

    private function createBackend()
    {
        $backend = new Horde_Imap_Client_Cache_Backend_Cache(array(
            'cacheob' => $this->cache,
            'slicesize' => 3
        ));
        $backend->setParams(array(
            'hostspec' => 'imap.example.com',
            'port' => 143,
            'username' => 'user'
        ));
        return $backend;
    }

    private function getCacheId($slice)
    {
        return implode('|', array(
            'horde_imap_client',
            'user',
            'foo',
            'imap.example.com',
            143,
            $slice,
            Horde_Imap_Client_Cache_Backend_Cache::VERSION
        ));
    }
}
