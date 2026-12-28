-- جدول تسجيل المهتمين بمشروع بريدة فيو (Neon PostgreSQL)
CREATE TABLE IF NOT EXISTS interest_leads (
    id BIGSERIAL PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(25) NOT NULL,
    email VARCHAR(150) NOT NULL,
    unit_type VARCHAR(80),
    sakani_beneficiary VARCHAR(10) NOT NULL,
    marketing_consent BOOLEAN NOT NULL DEFAULT FALSE,
    project_name VARCHAR(80) NOT NULL DEFAULT 'بريدة فيو',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- ترقية آمنة في حال كان الجدول موجوداً مسبقاً
ALTER TABLE interest_leads
    ADD COLUMN IF NOT EXISTS marketing_consent BOOLEAN NOT NULL DEFAULT FALSE;

CREATE INDEX IF NOT EXISTS idx_interest_leads_created_at
    ON interest_leads (created_at DESC);
