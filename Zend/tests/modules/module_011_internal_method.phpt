--TEST--
Modules: internal class methods are callable across a module but not from outside
--FILE--
<?php
module OrderManagement {
    public class Order {
        public function ship(): string {
            $inv = new \OrderManagement\InventoryEngine();
            return $inv->reserveStock();
        }
    }
    public class InventoryEngine {
        public function getStatus(): string { return "Active"; }
        internal function reserveStock(): string { return "reserved"; }
        internal static function audit(): string { return "audited"; }
    }
}

namespace {
    $order = new OrderManagement\Order();
    echo $order->ship(), "\n";

    $engine = new OrderManagement\InventoryEngine();
    echo $engine->getStatus(), "\n";

    try {
        $engine->reserveStock();
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }

    $cls = 'OrderManagement\InventoryEngine';
    try {
        $cls::audit();
    } catch (\Error $e) {
        echo $e->getMessage(), "\n";
    }
}
--EXPECT--
reserved
Active
Cannot call internal method OrderManagement\InventoryEngine::reserveStock() from outside its module
Cannot call internal method OrderManagement\InventoryEngine::audit() from outside its module
