<?php
/**
 * In-memory replacement for Horde_Cache.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Stub_Cache
{
    /** @var array  Stored data by cache ID. */
    private $data = array();

    public function get($id, $lifetime)
    {
        return isset($this->data[$id]) ? $this->data[$id] : false;
    }

    public function set($id, $data, $lifetime)
    {
        $this->data[$id] = $data;
    }

    public function expire($id)
    {
        unset($this->data[$id]);
    }

    public function clear()
    {
        $this->data = array();
    }
}
