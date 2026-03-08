FROM alpine:latest

# Install git and other essential tools
RUN apk add --no-cache \
    git \
    openssh-client \
    bash \
    curl

# Create git user
RUN addgroup -g 1000 git && \
    adduser -D -s /bin/bash -G git -u 1000 git

# Create git data directory
RUN mkdir -p /home/git && chown -R git:git /home/git

# Switch to git user
USER git

# Set working directory
WORKDIR /var/www/html

# Keep container running
CMD ["tail", "-f", "/dev/null"]
