<?php
if (!defined('ABSPATH')) { exit; }

final class WFF_Storage {
    // Apply only to dashboard aggregates, never to account balances or budget usage.
    public static function dashboard_included($alias) {
        $codes=self::table('tracking_codes');
        return "NOT EXISTS (SELECT 1 FROM $codes wff_ex WHERE wff_ex.household_id=$alias.household_id AND wff_ex.name=$alias.tracking_code AND wff_ex.include_dashboard=0)";
    }

    public static function table($name) {
        global $wpdb;
        $allowed = array('households','members','invites','categories','accounts','transactions','activity','loans','loan_payments','loan_amount_changes','receipts','subscriptions','card_payments','tracking_codes','note_templates');
        if (!in_array($name, $allowed, true)) { return ''; }
        return $wpdb->prefix . 'wff_' . $name;
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        $h = self::table('households');
        $m = self::table('members');
        $i = self::table('invites');
        $cat = self::table('categories');
        $codes = self::table('tracking_codes');
        $templates = self::table('note_templates');
        $a = self::table('accounts');
        $t = self::table('transactions');
        $card_payments = self::table('card_payments');
        $log = self::table('activity');
        $loans = self::table('loans');
        $loan_payments = self::table('loan_payments');
        $loan_amount_changes = self::table('loan_amount_changes');
        $receipts = self::table('receipts');

        dbDelta("CREATE TABLE $h (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(120) NOT NULL,
            owner_user_id bigint(20) unsigned NOT NULL,
            member_limit int(11) NOT NULL DEFAULT 5,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY owner_user_id (owner_user_id)
        ) $c;");
        dbDelta("CREATE TABLE $m (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            role varchar(16) NOT NULL DEFAULT 'viewer',
            joined_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY household_user (household_id,user_id),
            KEY user_id (user_id)
        ) $c;");
        dbDelta("CREATE TABLE $i (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            email varchar(190) NOT NULL,
            role varchar(16) NOT NULL DEFAULT 'editor',
            token_hash char(64) NOT NULL,
            expires_at datetime NOT NULL,
            accepted_at datetime DEFAULT NULL,
            created_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY household_id (household_id)
        ) $c;");
        dbDelta("CREATE TABLE $templates (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            category_id bigint(20) unsigned NOT NULL,
            note varchar(255) NOT NULL,
            note_hash char(64) NOT NULL,
            payment_method varchar(16) NOT NULL,
            account_id bigint(20) unsigned DEFAULT NULL,
            payment_channel_id bigint(20) unsigned DEFAULT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY household_category_note (household_id,category_id,note_hash)
        ) $c;");
        dbDelta("CREATE TABLE $codes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            name varchar(60) NOT NULL,
            budget decimal(14,2) DEFAULT NULL,
            include_dashboard tinyint(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            UNIQUE KEY household_name (household_id,name)
        ) $c;");
        dbDelta("CREATE TABLE $cat (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            scope varchar(16) NOT NULL,
            kind varchar(16) NOT NULL,
            name varchar(80) NOT NULL,
            color varchar(10) NOT NULL DEFAULT '#FFD93D',
            quick_notes text DEFAULT NULL,
            sort_order int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY category_unique (household_id,scope,kind,name),
            KEY category_order (household_id,scope,kind,sort_order),
            KEY household_id (household_id)
        ) $c;");
        dbDelta("CREATE TABLE $a (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            name varchar(80) NOT NULL,
            type varchar(16) NOT NULL,
            brand varchar(100) NOT NULL DEFAULT '',
            notes varchar(255) NOT NULL DEFAULT '',
            enabled tinyint(1) NOT NULL DEFAULT 1,
            sort_order int(11) NOT NULL DEFAULT 0,
            statement_day tinyint(3) unsigned DEFAULT NULL,
            due_day tinyint(3) unsigned DEFAULT NULL,
            funding_account_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY household_id (household_id)
        ) $c;");
        // Each card / closing date has one independently editable paid marker.
        // A linked card_payment ledger row is reference-only, never another expense.
        dbDelta("CREATE TABLE $card_payments (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            account_id bigint(20) unsigned NOT NULL,
            statement_on date NOT NULL,
            due_on date DEFAULT NULL,
            paid_on date NOT NULL,
            is_manual tinyint(1) NOT NULL DEFAULT 0,
            scope varchar(16) NOT NULL DEFAULT 'family',
            note varchar(255) NOT NULL DEFAULT '',
            tracking_code varchar(60) NOT NULL DEFAULT '',
            amount decimal(14,2) NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY household_card_statement (household_id,account_id,statement_on),
            KEY household_account (household_id,account_id),
            KEY household_paid_on (household_id,paid_on)
        ) $c;");
        // dbDelta compares types but does not reliably relax NOT NULL on an existing DATE.
        $due_column=$wpdb->get_row("SHOW COLUMNS FROM $card_payments LIKE 'due_on'",ARRAY_A);
        if($due_column && ($due_column['Null']??'NO')!=='YES')$wpdb->query("ALTER TABLE $card_payments MODIFY due_on date NULL");
        dbDelta("CREATE TABLE $t (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            occurred_on date NOT NULL,
            occurred_time varchar(5) DEFAULT NULL,
            scope varchar(16) NOT NULL,
            kind varchar(16) NOT NULL,
            category_id bigint(20) unsigned DEFAULT NULL,
            amount decimal(14,2) NOT NULL,
            currency varchar(3) NOT NULL DEFAULT 'TWD',
            original_amount decimal(14,2) DEFAULT NULL,
            fx_rate decimal(14,8) DEFAULT NULL,
            fx_date date DEFAULT NULL,
            note varchar(255) NOT NULL DEFAULT '',
            tracking_code varchar(60) NOT NULL DEFAULT '',
            card_payment_id bigint(20) unsigned DEFAULT NULL,
            payment_status varchar(12) NOT NULL DEFAULT 'paid',
            subscription_id bigint(20) unsigned DEFAULT NULL,
            subscription_due date DEFAULT NULL,
            loan_id bigint(20) unsigned DEFAULT NULL,
            loan_installment int(11) unsigned DEFAULT NULL,
            statement_on date DEFAULT NULL,
            payment_due_on date DEFAULT NULL,
            payment_method varchar(24) NOT NULL DEFAULT 'cash',
            payment_channel_id bigint(20) unsigned DEFAULT NULL,
            account_id bigint(20) unsigned DEFAULT NULL,
            destination_account_id bigint(20) unsigned DEFAULT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY card_payment_ref (card_payment_id),
            KEY household_code (household_id,tracking_code),
            UNIQUE KEY subscription_due (subscription_id,subscription_due),
            UNIQUE KEY loan_due (loan_id,loan_installment),
            KEY household_date (household_id,occurred_on),
            KEY household_scope (household_id,scope,kind,occurred_on),
            KEY account_id (account_id),
            KEY household_channel (household_id,payment_channel_id),
            KEY category_id (category_id)
        ) $c;");
        dbDelta("CREATE TABLE $log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            action varchar(60) NOT NULL,
            object_id bigint(20) unsigned NOT NULL DEFAULT 0,
            description varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY household_id (household_id)
        ) $c;");
        dbDelta("CREATE TABLE $loans (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            scope varchar(16) NOT NULL DEFAULT 'family',
            name varchar(120) NOT NULL,
            lender varchar(120) NOT NULL DEFAULT '',
            ledger_next int(11) unsigned NOT NULL DEFAULT 0,
            tracking_mode varchar(16) NOT NULL DEFAULT 'amortized',
            opening_principal decimal(15,2) NOT NULL,
            annual_rate decimal(8,4) NOT NULL DEFAULT 0,
            installments int(11) unsigned NOT NULL,
            monthly_payment decimal(15,2) NOT NULL,
            repayment_total decimal(15,2) NOT NULL DEFAULT 0,
            first_due_on date NOT NULL,
            due_day tinyint(3) unsigned NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'active',
            notes varchar(255) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY household_status (household_id,status)
        ) $c;");
        // Historical monthly loan increases: amount applies from its
        // installment onward; older paid installments keep their original terms.
        dbDelta("CREATE TABLE $loan_amount_changes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            loan_id bigint(20) unsigned NOT NULL,
            installment_no int(11) unsigned NOT NULL,
            monthly_payment decimal(15,2) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY loan_installment (loan_id,installment_no),
            KEY household_loan (household_id,loan_id)
        ) $c;");
        dbDelta("CREATE TABLE $loan_payments (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            loan_id bigint(20) unsigned NOT NULL,
            installment_no int(11) unsigned NOT NULL,
            due_on date NOT NULL,
            paid_on date NOT NULL,
            paid_amount decimal(15,2) NOT NULL,
            principal_amount decimal(15,2) DEFAULT NULL,
            interest_amount decimal(15,2) DEFAULT NULL,
            extra_principal decimal(15,2) NOT NULL DEFAULT 0,
            note varchar(255) NOT NULL DEFAULT '',
            payment_status varchar(12) NOT NULL DEFAULT 'paid',
            subscription_id bigint(20) unsigned DEFAULT NULL,
            subscription_due date DEFAULT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY loan_installment (loan_id,installment_no),
            KEY household_loan (household_id,loan_id),
            KEY paid_on (paid_on)
        ) $c;");
        // Store receipts inside the WordPress database instead of the publicly
        // reachable Media Library; reading still requires household membership.
        dbDelta("CREATE TABLE $receipts (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            transaction_id bigint(20) unsigned NOT NULL,
            mime varchar(32) NOT NULL,
            image_base64 longtext NOT NULL,
            stored_name varchar(80) NOT NULL DEFAULT '',
            attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
            file_size bigint(20) unsigned NOT NULL DEFAULT 0,
            sha256 char(64) NOT NULL DEFAULT '',
            filename varchar(190) NOT NULL DEFAULT '',
            uploaded_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY transaction_id (transaction_id),
            KEY attachment_id (attachment_id),
            KEY household_transaction (household_id,transaction_id)
        ) $c;");
        // dbDelta adds missing columns/indexes without dropping historical data.
        // Legacy account IDs, transaction funding links and categories remain unchanged.
        $subscriptions = self::table('subscriptions');
        dbDelta("CREATE TABLE $subscriptions (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            household_id bigint(20) unsigned NOT NULL,
            config longtext NOT NULL,
            next_index int unsigned NOT NULL DEFAULT 0,
            next_due date NOT NULL,
            active tinyint NOT NULL DEFAULT 1,
            created_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            KEY household_active (household_id,active),
            KEY active_due (active,next_due)
        ) $c;");
        update_option('wff_db_version' , WFF_VERSION);
    }

    public static function seed_categories($household_id) {
        global $wpdb;
        $definitions = array(
            'family' => array(
                'expense' => array('早餐','午餐','下午茶','晚餐','消夜','飲料','咖啡','買菜','好市多','生活用品','交通','醫療','保健品','娛樂','旅遊','管理費','其他'),
                'income' => array('薪資','獎金','退款','其他收入'),
            ),
            'business' => array(
                'income' => array('網頁設計費','主機費','網站修改費','維護費','其他收入'),
                'expense' => array('主機費','網域費','面板費','外掛費','稅費','借址登記','薪資','營運費用','其他支出'),
            ),
        );
        $colors = array('#FFD93D','#FF6B6B','#C4B5FD','#99D9EA','#B5EAD7','#FFDAC1');
        foreach ($definitions as $scope => $kinds) {
            foreach ($kinds as $kind => $names) {
                foreach ($names as $index => $name) {
                    $wpdb->insert(self::table('categories'), array(
                        'household_id' => $household_id, 'scope' => $scope, 'kind' => $kind,
                        'name' => $name, 'color' => $colors[$index % count($colors)],
                        'sort_order' => ($index + 1) * 10,
                        'created_at' => current_time('mysql', true),
                    ));
                }
            }
        }
    }

    public static function activity($household_id, $action, $object_id = 0, $description = '') {
        global $wpdb;
        $wpdb->insert(self::table('activity'), array(
            'household_id' => (int) $household_id,
            'user_id' => get_current_user_id(),
            'action' => sanitize_key($action),
            'object_id' => (int) $object_id,
            'description' => sanitize_text_field($description),
            'created_at' => current_time('mysql', true),
        ));
    }
}
