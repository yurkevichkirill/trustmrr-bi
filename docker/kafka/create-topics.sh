#!/bin/sh
# Создаёт топики системы и их DLT. Повторный запуск безопасен (--if-not-exists).
set -e
BS=kafka:9092
for t in trustmrr.sync.requested trustmrr.sync.completed analytics.model.recalculated analytics.anomaly.detected; do
  /opt/kafka/bin/kafka-topics.sh --bootstrap-server $BS --create --if-not-exists --topic "$t" --partitions 1 --replication-factor 1
  /opt/kafka/bin/kafka-topics.sh --bootstrap-server $BS --create --if-not-exists --topic "$t.DLT" --partitions 1 --replication-factor 1
done
/opt/kafka/bin/kafka-topics.sh --bootstrap-server $BS --list
