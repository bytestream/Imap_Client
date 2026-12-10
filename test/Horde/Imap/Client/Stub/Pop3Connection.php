<?php
/**
 * Scripted POP3 connection: returns the given server lines in order and
 * records the lines the client writes, or fails on write.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Stub_Pop3Connection
extends Horde_Imap_Client_Socket_Connection_Pop3
{
    /** @var string[]  Lines written by the client, without line endings. */
    public $written = array();

    /** @var boolean  Whether writing throws. */
    public $fail = false;

    /** @var string[] */
    private $responses;

    public function __construct(array $responses)
    {
        $this->responses = $responses;
        $this->_connected = true;
    }

    public function close()
    {
        $this->_connected = false;
    }

    public function write($data, $debug = true)
    {
        if ($this->fail) {
            throw new RuntimeException('Write failed.');
        }
        $this->written[] = $data;
    }

    public function read($size = null)
    {
        if (!$this->responses) {
            throw new LogicException('No scripted server response left.');
        }

        return array_shift($this->responses) . "\r\n";
    }
}
