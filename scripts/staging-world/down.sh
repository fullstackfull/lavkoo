#!/usr/bin/env bash
# Stops the world. Data, logs and settings stay. `down.sh workers` stops only the workers and the scheduler.
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/lib.sh"
for name in scheduler worker-1 worker-2; do halt "$name"; done
[ "${1:-}" = workers ] && { echo 'world: the workers and the scheduler are stopped'; exit 0; }
for name in nginx fpm pay redis outside; do halt "$name"; done
wall_down
echo 'world: stopped'
