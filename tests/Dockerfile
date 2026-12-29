# The same PHP and extensions as the server (QLVR-IT/ITFlow-Docker), plus Node.js to check the JavaScript
FROM alpine:3.25.1
RUN apk add --no-cache git nodejs php85 php85-intl php85-mysqli php85-curl php85-imap php85-pecl-mailparse php85-gd \
      php85-mbstring php85-ctype php85-session php85-posix php85-xml php85-dom php85-fileinfo php85-zip php85-tokenizer curl && \
    ln -sf /usr/bin/php85 /usr/bin/php && \
    sed -i -e 's/^memory_limit = .*/memory_limit = 512M/' /etc/php85/php.ini
