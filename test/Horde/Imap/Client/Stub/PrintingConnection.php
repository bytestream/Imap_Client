<?php
/**
 * Scripted IMAP connection that prints each line the client writes, or
 * fails on write.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Stub_PrintingConnection
extends Horde_Imap_Client_Stub_Connection
{
    /** @var boolean  Whether writing throws. */
    public $fail = false;

    public function write($data, $eol = false)
    {
        if ($this->fail) {
            throw new RuntimeException('Write failed.');
        }
        parent::write($data, $eol);
        if ($eol) {
            echo end($this->written), "\n";
        }
    }
}
