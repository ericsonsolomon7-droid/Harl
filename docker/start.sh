#!/bin/sh
set -e

PORT="${PORT:-8080}"
sed -i "s/8080/$PORT/g" /etc/apache2/sites-available/000-default.conf

for module in mpm_event mpm_worker; do
  module_file="/etc/apache2/mods-enabled/$module.load"
  if [ -e "$module_file" ] || [ -L "$module_file" ]; then
    a2dismod "$module"
  fi
done
a2enmod mpm_prefork
apache2ctl -t

pdf_upload_directory=/var/www/html/storage/uploads/ebooks
seller_upload_directory="$pdf_upload_directory/sellers"
public_seller_upload_directory=/var/www/html/public/uploads/sellers
mkdir -p "$pdf_upload_directory" "$seller_upload_directory"
if [ -d "$public_seller_upload_directory" ] && [ ! -L "$public_seller_upload_directory" ]; then
  rmdir "$public_seller_upload_directory"
fi
ln -sfn "$seller_upload_directory" "$public_seller_upload_directory"
chown www-data:www-data "$pdf_upload_directory" "$seller_upload_directory"
chmod 0750 "$pdf_upload_directory" "$seller_upload_directory"

railway_database_url="${MYSQL_URL:-${MYSQLDATABASE_URL:-${DATABASE_URL:-}}}"
railway_host=""
railway_port=""
railway_database=""
railway_username=""
railway_password=""

if [ -n "$railway_database_url" ]; then
  railway_host=$(URL="$railway_database_url" php -r '$u=parse_url(getenv("URL")); echo isset($u["host"]) ? $u["host"] : "";')
  railway_port=$(URL="$railway_database_url" php -r '$u=parse_url(getenv("URL")); echo isset($u["port"]) ? $u["port"] : "3306";')
  railway_database=$(URL="$railway_database_url" php -r '$u=parse_url(getenv("URL")); echo isset($u["path"]) ? ltrim($u["path"], "/") : "";')
  railway_username=$(URL="$railway_database_url" php -r '$u=parse_url(getenv("URL")); echo isset($u["user"]) ? $u["user"] : "";')
  railway_password=$(URL="$railway_database_url" php -r '$u=parse_url(getenv("URL")); echo isset($u["pass"]) ? $u["pass"] : "";')
fi

export DB_HOST="${DB_HOST:-${MYSQLHOST:-${MYSQL_HOST:-${railway_host:-127.0.0.1}}}}"
export DB_PORT="${DB_PORT:-${MYSQLPORT:-${MYSQL_PORT:-${railway_port:-3306}}}}"
export DB_DATABASE="${DB_DATABASE:-${MYSQLDATABASE:-${MYSQL_DATABASE:-${railway_database:-bookstore_db}}}}"
export DB_USERNAME="${DB_USERNAME:-${MYSQLUSER:-${MYSQL_USER:-${railway_username:-root}}}}"
export DB_PASSWORD="${DB_PASSWORD:-${MYSQLPASSWORD:-${MYSQL_PASSWORD:-${railway_password:-}}}}"

initialize_database() {
  if [ -z "$DB_HOST" ] || [ "$DB_HOST" = "127.0.0.1" ]; then
    return
  fi

  export MYSQL_PWD="$DB_PASSWORD"
  max_attempts=60
  attempt=1
  ping_error=""

  while ! mysqladmin ping --connect-timeout=5 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" --silent >/dev/null 2>&1; do
    if [ "$attempt" -eq 1 ]; then
      ping_error=$(mysqladmin ping --connect-timeout=5 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" 2>&1 || true)
    fi
    if [ "$attempt" -ge "$max_attempts" ]; then
      echo "MySQL did not become ready after $((max_attempts * 2)) seconds; host=$DB_HOST port=$DB_PORT database=$DB_DATABASE" >&2
      if [ -n "$ping_error" ]; then
        echo "MySQL ping error: $ping_error" >&2
      fi
      return
    fi
    attempt=$((attempt + 1))
    sleep 2
  done

  if ! mysql --connect-timeout=5 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "CREATE TABLE IF NOT EXISTS purchases (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      book_id BIGINT UNSIGNED NOT NULL,
      order_id BIGINT UNSIGNED NOT NULL,
      purchased_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      UNIQUE KEY uq_purchases_user_book (user_id, book_id),
      KEY idx_purchases_order (order_id),
      CONSTRAINT fk_purchases_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
      CONSTRAINT fk_purchases_book FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE CASCADE,
      CONSTRAINT fk_purchases_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT
    ) ENGINE=InnoDB;"; then
    echo "Could not ensure the purchases table exists in $DB_DATABASE" >&2
    return
  fi

  sample_pdf_column=$(mysql --connect-timeout=5 -N -B -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'books' AND column_name = 'sample_pdf';") || {
    echo "Could not check the books.sample_pdf column in $DB_DATABASE" >&2
    return
  }
  if [ "$sample_pdf_column" != "1" ] && ! mysql --connect-timeout=5 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "ALTER TABLE books ADD COLUMN sample_pdf VARCHAR(500) NULL;"; then
    echo "Could not ensure the books.sample_pdf column exists in $DB_DATABASE" >&2
    return
  fi

  full_pdf_column=$(mysql --connect-timeout=5 -N -B -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'books' AND column_name = 'full_pdf';") || {
    echo "Could not check the books.full_pdf column in $DB_DATABASE" >&2
    return
  }
  if [ "$full_pdf_column" != "1" ] && ! mysql --connect-timeout=5 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "ALTER TABLE books ADD COLUMN full_pdf VARCHAR(500) NULL;"; then
    echo "Could not ensure the books.full_pdf column exists in $DB_DATABASE" >&2
    return
  fi

  if ! mysql --connect-timeout=5 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "CREATE TABLE IF NOT EXISTS audit_logs (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NULL,
      action VARCHAR(120) NOT NULL,
      details JSON NULL,
      ip_address VARBINARY(16) NULL,
      created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (id),
      KEY idx_audit_logs_user_date (user_id, created_at),
      KEY idx_audit_logs_action_date (action, created_at),
      CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB;"; then
    echo "Could not ensure the audit_logs table exists in $DB_DATABASE" >&2
    return
  fi

  table_count=$(mysql --connect-timeout=5 -N -B -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('users', 'categories', 'books');" 2>/dev/null || printf '0')

  if [ "$table_count" != "3" ]; then
    echo "Initializing Harl database schema in $DB_DATABASE"
    if ! sed '/^CREATE DATABASE/,/;$/d;/^USE /d' /var/www/html/database/bookstore.sql \
      | mysql --connect-timeout=10 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE"; then
      echo "Harl database schema initialization failed" >&2
    fi
  fi

  core_tables=$(mysql --connect-timeout=5 -N -B -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" \
    -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('users', 'categories', 'books');" 2>/dev/null || printf '0')
  echo "Harl core database tables ready: $core_tables/3"
}

initialize_database &
exec apache2-foreground
