#!/bin/sh
set -eu

read_secret() {
    value=$(tr -d '\r' < "/run/secrets/$1")
    case "$value" in
        *[!0-9a-fA-F]*) return 1 ;;
    esac
    [ "${#value}" -eq 64 ] || return 1
    printf '%s' "$value"
}

usage() {
    printf '%s\n' 'Usage: provision-db.sh prepare|finish' >&2
    exit 2
}

[ "$#" -eq 1 ] || usage
case "$1" in prepare|finish) ;; *) usage ;; esac

umask 077
client_file=$(mktemp)
trap 'rm -f "$client_file"' EXIT
root_secret=$(read_secret db_root) || {
    printf '%s\n' 'Expected a 64-character hex database root secret.' >&2
    exit 1
}
printf '[client]\nuser=root\npassword=%s\nprotocol=socket\n' "$root_secret" > "$client_file"

sql() {
    # Keep authentication material out of command arguments and error output.
    mariadb --defaults-extra-file="$client_file" --batch --skip-column-names "$@" 2>/dev/null
}

case "$1" in
    prepare)
        installer_secret=$(read_secret db_installer) &&
        runtime_secret=$(read_secret db_runtime) &&
        [ "$root_secret" != "$installer_secret" ] &&
        [ "$root_secret" != "$runtime_secret" ] &&
        [ "$installer_secret" != "$runtime_secret" ] || {
            printf '%s\n' 'Use three distinct 64-character hex database secrets.' >&2
            exit 1
        }

        before=$(sql -e "SELECT (SELECT COUNT(*) FROM information_schema.SCHEMATA
            WHERE SCHEMA_NAME='furnishme_app') + (SELECT COUNT(*) FROM mysql.user
            WHERE User IN ('furnishme_installer','furnishme_runtime'));")
        [ "$before" = 0 ] || {
            printf '%s\n' 'FurnishMe schema or accounts already exist. Inspect the volume before proceeding.' >&2
            exit 1
        }

        # This temporary schema-scoped installer is also the immutable trigger definer.
        # The web account has only USAGE until finish runs against the installed schema.
        if ! sql <<SQL
CREATE DATABASE furnishme_app CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER 'furnishme_installer'@'%' IDENTIFIED BY '$installer_secret';
CREATE USER 'furnishme_runtime'@'%' IDENTIFIED BY '$runtime_secret';
GRANT CREATE, SELECT, INSERT, TRIGGER, CREATE TEMPORARY TABLES
  ON furnishme_app.* TO 'furnishme_installer'@'%';
GRANT CREATE, UPDATE ON furnishme_app.furnishme_installation TO 'furnishme_installer'@'%';
SQL
        then
            printf '%s\n' 'Database preparation failed. Inspect the dedicated schema and accounts for partial setup.' >&2
            exit 1
        fi
        printf '%s\n' 'Dedicated empty furnishme_app schema and distinct installer/runtime accounts prepared.'
        ;;
    finish)
        tables=$(sql -e "SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA='furnishme_app' AND TABLE_TYPE='BASE TABLE';")
        marker=$(sql -e "SELECT COUNT(*) FROM information_schema.TABLES
            WHERE TABLE_SCHEMA='furnishme_app' AND TABLE_NAME='furnishme_installation';")
        admins=$(sql -e "SELECT COUNT(*) FROM furnishme_app.users WHERE role='admin' AND is_active=1;")
        definers=$(sql -e "SELECT COUNT(*) FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA='furnishme_app' AND DEFINER='furnishme_installer@%';")
        [ "$marker" = 1 ] && [ "$tables" = 13 ] && [ "$admins" = 1 ] && [ "$definers" = 6 ] || {
            printf '%s\n' 'Expected the canonical application tables, one active Administrator and six installer-defined triggers.' >&2
            exit 1
        }
        if [ "$marker" = 1 ]; then
            complete=$(sql -e "SELECT COUNT(*) FROM furnishme_app.furnishme_installation AS i
                JOIN furnishme_app.users AS u ON u.id=i.owner_id
                WHERE i.id=1 AND BINARY i.profile='clean-mmk-v3' AND i.stage='complete' AND u.role='admin' AND u.is_active=1;")
            [ "$complete" = 1 ] || {
                printf '%s\n' 'Complete and verify the selected profile with scripts/install.php finish before enabling web access.' >&2
                exit 1
            }
            evaluation=$(sql -e "SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA='furnishme_app' AND TABLE_NAME='furnishme_installation' AND COLUMN_NAME='evaluation_id';")
            if [ "$evaluation" = 1 ]; then
                generated=$(sql -e "SELECT COUNT(*) FROM furnishme_app.furnishme_installation
                    WHERE id=1 AND profile='clean-mmk-v3' AND demo_operation_id IS NOT NULL AND demo_reference_utc IS NOT NULL;")
                [ "$generated" = 1 ] || {
                    printf '%s\n' 'Complete synthetic evaluation generation and retrieve Customer access before enabling web access.' >&2
                    exit 1
                }
            fi
        fi

        if ! sql <<'SQL'
GRANT SELECT, INSERT ON furnishme_app.catalogue_import_receipts TO 'furnishme_runtime'@'%';
GRANT SHOW VIEW ON furnishme_app.* TO 'furnishme_runtime'@'%';
GRANT SELECT (id, profile, stage) ON furnishme_app.furnishme_installation TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (username, email, password_hash), UPDATE (username, updated_at)
  ON furnishme_app.users TO 'furnishme_runtime'@'%';
GRANT SELECT, DELETE, INSERT (name_en, name_my, slug, description_en, description_my), UPDATE (name_en, name_my, slug, description_en, description_my, is_active)
  ON furnishme_app.categories TO 'furnishme_runtime'@'%';
GRANT SELECT, DELETE, INSERT (category_id, sku, name_en, name_my, slug, description_en, description_my, price, stock_quantity, image_path, is_active, is_featured),
  UPDATE (category_id, sku, name_en, name_my, slug, description_en, description_my, price, stock_quantity, image_path, is_active, is_featured)
  ON furnishme_app.products TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (sender_name, sender_email, phone_number, subject, message_body, status, created_at, updated_at),
  UPDATE (status, updated_at) ON furnishme_app.contact_messages TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (order_reference, user_id, recipient_name, phone_number, delivery_address, delivery_notes, currency, order_total, payment_method, status, checkout_token),
  UPDATE (recipient_name, phone_number, delivery_address, delivery_notes, status)
  ON furnishme_app.orders TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (order_id, product_id, product_name_en, product_name_my, sku, unit_price, quantity, line_total)
  ON furnishme_app.order_items TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (order_id, receipt_reference, amount, currency, payment_method, recorded_by, paid_at)
  ON furnishme_app.order_payments TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (payment_id, operation_id, recorded_by, reason, amount, currency, paid_out_at_utc)
  ON furnishme_app.order_refunds TO 'furnishme_runtime'@'%';
GRANT SELECT, INSERT (product_id, actor_user_id, product_name_en, product_name_my, sku, actor_username, delta, quantity_before, quantity_after, reason, reference, operation_id, request_hash, origin)
  ON furnishme_app.stock_movements TO 'furnishme_runtime'@'%';
GRANT SELECT (id, currency, business_timezone, start_date, start_at_utc)
  ON furnishme_app.cashbooks TO 'furnishme_runtime'@'%';

ALTER USER 'furnishme_installer'@'%' ACCOUNT LOCK;
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'furnishme_installer'@'%';
GRANT TRIGGER ON furnishme_app.cashbooks TO 'furnishme_installer'@'%';
GRANT TRIGGER ON furnishme_app.cashbook_entries TO 'furnishme_installer'@'%';
GRANT TRIGGER ON furnishme_app.order_refunds TO 'furnishme_installer'@'%';
SQL
        then
            printf '%s\n' 'Database finalization failed. Inspect grants before starting the web service.' >&2
            exit 1
        fi
        printf '%s\n' 'Restricted web grants applied. Installer locked and retained as trigger definer.'
        ;;
esac
