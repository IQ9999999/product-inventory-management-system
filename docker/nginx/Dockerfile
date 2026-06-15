# nginx image for the Product Inventory Management System.
#
# In production there is no bind mount, so nginx needs its own copy of the
# Laravel public/ directory: it serves static files directly and uses
# try_files to check file existence before proxying PHP to the app container.
FROM nginx:alpine

# Site configuration (document root public/, fastcgi proxy to app:9000).
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# Public web root. PHP files are executed by php-fpm in the "app" container;
# nginx only needs them present to satisfy try_files and serve static assets.
COPY --chown=nginx:nginx public /var/www/html/public
