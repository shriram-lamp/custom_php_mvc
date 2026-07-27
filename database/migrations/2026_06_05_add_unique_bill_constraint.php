<?php
/**
 * Migration: Add unique constraint to bills_multi_company
 * 
 * Prevents duplicate bill entries based on org_id, vendor_id, bill_no, and bill_date
 * Timestamp: 2026-06-05
 */

class Migration_Add_Unique_Bill_Constraint
{
    public function up()
    {
        global $db;
        
        $table = 'bills_multi_company';
        $constraintName = 'unique_bill_entry';
        
        // Check if constraint already exists
        $checkSql = "SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                    WHERE TABLE_SCHEMA = DATABASE() 
                    AND TABLE_NAME = ? 
                    AND CONSTRAINT_NAME = ?";
        
        $stmt = $db->prepare($checkSql);
        $stmt->execute([$table, $constraintName]);
        
        if ($stmt->rowCount() === 0) {
            // Add the unique constraint
            $alterSql = "ALTER TABLE `{$table}` 
                        ADD CONSTRAINT `{$constraintName}` 
                        UNIQUE KEY (`org_id`, `vendor_id`, `bill_no`, `bill_date`)";
            
            $db->exec($alterSql);
            echo "✓ Added unique constraint '{$constraintName}' to table '{$table}'\n";
            return true;
        } else {
            echo "⚠ Unique constraint '{$constraintName}' already exists on table '{$table}'\n";
            return true;
        }
    }
    
    public function down()
    {
        global $db;
        
        $table = 'bills_multi_company';
        $constraintName = 'unique_bill_entry';
        
        $dropSql = "ALTER TABLE `{$table}` DROP INDEX `{$constraintName}`";
        
        try {
            $db->exec($dropSql);
            echo "✓ Removed unique constraint '{$constraintName}' from table '{$table}'\n";
            return true;
        } catch (Exception $e) {
            echo "⚠ Could not remove constraint: " . $e->getMessage() . "\n";
            return false;
        }
    }
}
