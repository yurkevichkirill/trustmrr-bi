<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ограничения предметной области (CHECK), представление производных показателей v_startup_metrics
 * и наполнение справочников: роли, типы аномалий, правила целостности R01–R18, модели и факторы.
 */
final class Version20261125110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CHECK-ограничения, представление v_startup_metrics, справочники';
    }

    public function up(Schema $schema): void
    {
        // Допустимые значения перечислений
        $checks = [
            'users' => ["chk_users_status CHECK (status IN ('ACTIVE','BLOCKED'))"],
            'startups' => ["chk_startups_audience CHECK (target_audience IN ('B2B','B2C'))"],
            'sync_runs' => [
                "chk_sync_status CHECK (status IN ('REQUESTED','RUNNING','COMPLETED','PARTIAL','FAILED'))",
                "chk_sync_trigger CHECK (trigger IN ('SCHEDULED','MANUAL'))",
                "chk_sync_scope CHECK (scope IN ('ON_SALE','FULL'))",
                'chk_sync_counters CHECK (last_page >= 0 AND requests_made >= 0 AND records_received >= 0)',
                'chk_sync_period CHECK (finished_at IS NULL OR started_at IS NULL OR finished_at >= started_at)',
            ],
            // Отрицательные значения не запрещаются: их помечает правило R15 и исключает из моделей
            'startup_snapshots' => [
                'chk_snap_dr CHECK (domain_rating IS NULL OR domain_rating BETWEEN 0 AND 100)',
            ],
            'integrity_rules' => ["chk_rules_action CHECK (action IN ('FLAG','IGNORE_FACTOR','EXCLUDE_FROM_MODEL'))"],
            'analytic_models' => [
                "chk_models_code CHECK (code IN ('FAIR_PRICE','SEGMENTS'))",
                "chk_models_method CHECK (method IN ('OLS_LOG','KMEANS'))",
                'chk_models_params CHECK (min_revenue_usd >= 0 AND anomaly_k_sigma > 0 AND min_r2 BETWEEN 0 AND 1 AND growth_clip_low_pct BETWEEN 0 AND 50 AND growth_clip_high_pct BETWEEN 50 AND 100 AND (cluster_count IS NULL OR cluster_count BETWEEN 2 AND 10))',
            ],
            'model_runs' => [
                "chk_runs_status CHECK (status IN ('CREATED','TRAINING','VALIDATING','ACTIVE','DEGRADED','FAILED','ARCHIVED'))",
                'chk_runs_r2 CHECK (r2 IS NULL OR r2 BETWEEN 0 AND 1)',
            ],
            'model_estimates' => ['chk_estimates_ci CHECK (ci_low <= predicted_value AND predicted_value <= ci_high)'],
            'anomalies' => [
                "chk_anomalies_status CHECK (status IN ('NEW','CONFIRMED','REJECTED','CLOSED'))",
                'chk_anomalies_source CHECK (model_run_id IS NOT NULL OR rule_id IS NOT NULL)',
                'chk_anomalies_review CHECK ((status IN (\'CONFIRMED\',\'REJECTED\')) = (reviewed_at IS NOT NULL) OR status = \'CLOSED\')',
            ],
            'notification_subscriptions' => ["chk_subs_channel CHECK (channel IN ('IN_APP','EMAIL'))"],
            'notifications' => [
                "chk_notif_kind CHECK (kind IN ('ANOMALY','MODEL_DEGRADED','SYNC_FAILED'))",
                "chk_notif_status CHECK (status IN ('CREATED','SENT','READ','FAILED'))",
                "chk_notif_anomaly CHECK ((kind = 'ANOMALY') = (anomaly_id IS NOT NULL))",
            ],
            'exchange_rates' => ['chk_rates_positive CHECK (rate_byn > 0 AND scale > 0)'],
            'refresh_tokens' => ['chk_tokens_expiry CHECK (expires_at > issued_at)'],
        ];
        foreach ($checks as $table => $list) {
            foreach ($list as $c) {
                $this->addSql("ALTER TABLE $table ADD CONSTRAINT $c");
            }
        }

        // Поиск по названию в каталоге
        $this->addSql('CREATE INDEX idx_startups_name_lower ON startups (lower(name))');

        // Производные показатели не хранятся (3НФ), а вычисляются в представлении
        $this->addSql(<<<'SQL'
            CREATE VIEW v_startup_metrics AS
            SELECT s.id AS snapshot_id, s.startup_id, s.sync_run_id, s.fetched_at,
                   s.revenue_last_30d * 12 AS arr,
                   CASE WHEN s.revenue_last_30d > 0 AND s.asking_price > 0
                        THEN s.asking_price / (s.revenue_last_30d * 12) END AS multiple,
                   CASE WHEN s.revenue_last_30d > 0
                        THEN least(coalesce(s.mrr, 0) / s.revenue_last_30d, 1) END AS mrr_share,
                   CASE WHEN st.founded_date IS NOT NULL
                        THEN (s.fetched_at::date - st.founded_date) / 365.25 END AS age_years,
                   CASE WHEN s.visitors_30d > 0 THEN s.revenue_last_30d / s.visitors_30d END AS revenue_per_visitor,
                   CASE WHEN s.previous_asking_price > s.asking_price AND s.previous_asking_price > 0
                        THEN 100.0 * (s.asking_price - s.previous_asking_price) / s.previous_asking_price END AS price_drop_pct
            FROM startup_snapshots s
            JOIN startups st ON st.id = s.startup_id
            SQL);

        // Справочники
        $this->addSql("INSERT INTO roles (code, name) VALUES ('ROLE_ANALYST', 'Аналитик'), ('ROLE_ADMIN', 'Администратор')");
        $this->addSql("INSERT INTO anomaly_types (code, name) VALUES
            ('OVERPRICED', 'Цена выше справедливой'),
            ('UNDERPRICED', 'Цена ниже справедливой'),
            ('DATA_INCONSISTENCY', 'Противоречивые данные'),
            ('EXTREME_GROWTH', 'Экстремальный рост'),
            ('OUTLIER', 'Выброс')");
        $rules = [
            ['R01', 'Короткая история: общая выручка меньше двух месячных, рост ненадёжен', 'IGNORE_FACTOR', null],
            ['R02', 'Выручка за 30 дней больше общей выручки', 'EXCLUDE_FROM_MODEL', 'DATA_INCONSISTENCY'],
            ['R03', 'Нулевая выручка за 30 дней', 'FLAG', null],
            ['R04', 'MRR больше выручки за 30 дней в 1,5 раза', 'FLAG', null],
            ['R05', 'MRR меньше 1 % выручки за 30 дней', 'FLAG', null],
            ['R06', 'Мультипликатор API расходится с расчётным', 'FLAG', null],
            ['R07', 'Выручка на посетителя API расходится с расчётной', 'FLAG', null],
            ['R08', 'Рост за 30 дней больше 1000 %', 'FLAG', 'EXTREME_GROWTH'],
            ['R09', 'Дата основания 1 января (вероятная заглушка)', 'IGNORE_FACTOR', null],
            ['R10', 'Дата основания в будущем', 'IGNORE_FACTOR', 'DATA_INCONSISTENCY'],
            ['R11', 'Основан позже выставления на продажу', 'FLAG', 'DATA_INCONSISTENCY'],
            ['R12', 'На продаже без цены', 'FLAG', null],
            ['R13', 'Цена указана, но стартап не на продаже', 'FLAG', null],
            ['R14', 'Маржа вне диапазона 0–100 %', 'FLAG', 'DATA_INCONSISTENCY'],
            ['R15', 'Отрицательные значения показателей', 'EXCLUDE_FROM_MODEL', 'DATA_INCONSISTENCY'],
            ['R16', 'Цена повышена относительно предыдущей', 'FLAG', null],
            ['R17', 'Цена снижена относительно предыдущей', 'FLAG', null],
            ['R18', 'Число клиентов равно нулю при ненулевой выручке', 'FLAG', null],
        ];
        foreach ($rules as [$code, $desc, $action, $type]) {
            $typeSql = null === $type ? 'NULL' : "(SELECT id FROM anomaly_types WHERE code = '$type')";
            $this->addSql("INSERT INTO integrity_rules (code, description, action, is_enabled, anomaly_type_id) VALUES ('$code', '$desc', '$action', true, $typeSql)");
        }
        $this->addSql("INSERT INTO analytic_models (code, name, method, min_revenue_usd, anomaly_k_sigma, min_r2, growth_clip_low_pct, growth_clip_high_pct, cluster_count, updated_at) VALUES
            ('FAIR_PRICE', 'Модель справедливой цены', 'OLS_LOG', 100, 2, 0.6, 1, 99, NULL, now()),
            ('SEGMENTS', 'Сегменты стартапов (k-средних)', 'KMEANS', 0, 2, 0, 1, 99, 2, now())");
        $this->addSql("INSERT INTO model_factors (code, name, unit) VALUES
            ('intercept', 'Свободный член', NULL),
            ('ln_arr', 'Логарифм годовой выручки', 'ln долл.'),
            ('growth', 'Рост выручки за 30 дней', '%'),
            ('age', 'Возраст стартапа', 'лет'),
            ('mrr_share', 'Доля подписочной выручки', 'доля'),
            ('mobile', 'Мобильное приложение', '0/1')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP VIEW IF EXISTS v_startup_metrics');
        $this->addSql('DROP INDEX IF EXISTS idx_startups_name_lower');
        // Справочники удаляются вместе с зависимыми данными (пользователи, аномалии, версии моделей)
        $this->addSql('TRUNCATE model_factors, analytic_models, integrity_rules, anomaly_types, roles RESTART IDENTITY CASCADE');
        // CHECK-ограничения удаляются вместе с таблицами при откате первой миграции
    }
}
