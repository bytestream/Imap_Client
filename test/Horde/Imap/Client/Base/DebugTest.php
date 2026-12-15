<?php
/**
 * Tests that debug objects are freed once they are no longer used.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Base_DebugTest extends \PHPUnit\Framework\TestCase
{
    public function testDroppedDebugClosesItsStream()
    {
        $before = get_resources('stream');
        $debug = new Horde_Imap_Client_Base_Debug('php://memory');
        $opened = array_keys(array_diff_key(get_resources('stream'), $before));

        unset($debug);

        $this->assertCount(1, $opened);
        $this->assertSame(array(), array_intersect($opened, array_keys(get_resources('stream'))));
    }
}
