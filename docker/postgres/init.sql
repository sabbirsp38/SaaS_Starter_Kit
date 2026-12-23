SELECT 'CREATE DATABASE saas_kit_testing OWNER saas'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'saas_kit_testing')\gexec
