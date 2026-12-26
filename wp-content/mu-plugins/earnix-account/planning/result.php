<?php
defined('ABSPATH') || exit;

function earnix_plan_result(array $payload, array $evidence = []): ?array {
    $readiness = $payload['readiness'] ?? null;
    $primary = $payload['primary'] ?? null;
    $score = $payload['risk_score'] ?? null;
    $monthly = $payload['monthly_applied'] ?? null;
    if (!in_array($readiness, ['ready', 'pause', 'limited'], true) || !earnix_plan_percent($score)
        || !is_array($payload['markets'] ?? null) || count($payload['markets']) !== count(EARNIX_PLAN_MARKETS)
        || !is_array($payload['allocation'] ?? null) || ($readiness === 'ready') !== is_string($primary)) {
        return null;
    }
    if ($monthly !== null && (!earnix_plan_amount($monthly) || ($readiness !== 'ready' && $monthly !== 0))) {
        return null;
    }
    $summary = earnix_plan_text($payload['summary'] ?? null);
    $status = earnix_plan_text($payload['financial_status'] ?? null);
    $warnings = earnix_plan_messages($payload['warnings'] ?? null);
    $next_steps = earnix_plan_messages($payload['next_steps'] ?? null);
    if (!$summary || !$status || $warnings === null || !$next_steps) {
        return null;
    }

    $markets = [];
    foreach ($payload['markets'] as $market) {
        $id = $market['id'] ?? null;
        $market_score = $market['score'] ?? null;
        $eligible = $market['eligible'] ?? null;
        $date = $market['date'] ?? null;
        $reason = earnix_plan_text($market['reason'] ?? null);
        $risk = earnix_plan_text($market['risk'] ?? null);
        if (!is_string($id) || !isset(EARNIX_PLAN_MARKETS[$id]) || isset($markets[$id]) || !is_bool($eligible)
            || ($market_score !== null && !earnix_plan_percent($market_score)) || !$reason || !$risk
            || ($eligible && ($readiness !== 'ready' || $market_score === null))
            || ($date !== null && (!is_string($date) || !isset(EARNIX_PLAN_MARKET_SERIES[$id]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)))
            || (($market_score === null) !== ($date === null))) {
            return null;
        }
        $scenarios = $market['scenarios'] ?? null;
        if ($scenarios !== null) {
            if (!$eligible || $date === null || !is_array($scenarios) || !is_int($scenarios['months'] ?? null)
                || $scenarios['months'] < 1 || $scenarios['months'] > 120) {
                return null;
            }
            foreach (['low', 'mid', 'high'] as $variant) {
                $value = $scenarios[$variant] ?? null;
                if ((!is_int($value) && !is_float($value)) || !is_finite($value) || $value < -100) {
                    return null;
                }
            }
            if ($scenarios['low'] > $scenarios['mid'] || $scenarios['mid'] > $scenarios['high']) {
                return null;
            }
            $scenarios = array_intersect_key($scenarios, array_flip(['months', 'low', 'mid', 'high']));
        }
        $reference = $evidence[$id]['reference'] ?? null;
        $markets[$id] = ['id' => $id, 'score' => $market_score, 'eligible' => $eligible, 'date' => $date,
            'series' => $date === null && $reference === null ? null : EARNIX_PLAN_MARKET_SERIES[$id],
            'reason' => $reason, 'risk' => $risk, 'scenarios' => $scenarios];
        if ($reference !== null) {
            $markets[$id]['reference'] = $reference + ['date' => $evidence[$id]['date']];
        }
    }

    $allocation = [];
    foreach ($payload['allocation'] as $item) {
        $id = $item['id'] ?? null;
        $share = $item['share'] ?? null;
        if (!is_string($id) || ($id !== 'reserve' && empty($markets[$id]['eligible'])) || isset($allocation[$id]) || !earnix_plan_percent($share) || $share === 0) {
            return null;
        }
        $allocation[$id] = ['id' => $id, 'share' => $share];
    }
    if (($readiness !== 'ready' && $allocation)
        || ($readiness === 'ready' && (empty($markets[$primary]['eligible']) || !isset($allocation[$primary]) || array_sum(array_column($allocation, 'share')) !== 100))) {
        return null;
    }
    $result = ['readiness' => $readiness, 'primary' => $primary, 'risk_score' => $score, 'summary' => $summary,
        'reserve_caution' => ($payload['reserve_caution'] ?? false) === true,
        'financial_status' => $status, 'warnings' => $warnings, 'next_steps' => $next_steps,
        'allocation' => array_values($allocation), 'markets' => array_values($markets), 'created' => gmdate(DATE_ATOM)];
    if ($monthly !== null) {
        $result['monthly_applied'] = $monthly;
    }
    if (is_bool($payload['explained_by_ai'] ?? null)) {
        $result['explained_by_ai'] = $payload['explained_by_ai'];
    }
    return $result;
}

function earnix_plan_percent(mixed $value): bool {
    return is_int($value) && $value >= 0 && $value <= 100;
}

function earnix_plan_text(mixed $value): ?string {
    if (!is_string($value) || mb_strlen($value) > 700) {
        return null;
    }
    return sanitize_text_field($value) ?: null;
}

function earnix_plan_messages(mixed $values): ?array {
    if (!is_array($values) || !array_is_list($values) || count($values) > 8) {
        return null;
    }
    $messages = array_map('earnix_plan_text', $values);
    return in_array(null, $messages, true) ? null : $messages;
}
