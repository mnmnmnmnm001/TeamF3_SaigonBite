<?php
declare(strict_types=1);

namespace SaigonBite\View;

/** Office staff screen: open complaints and the refund decision. */
final class ComplaintView extends View
{
    public function collectInput(array $post, int $staffId): array
    {
        return ['action' => 'decide', 'staff_id' => $staffId, 'complaint_id' => (int) ($post['complaint_id'] ?? 0),
            'decision' => $post['decision'] ?? '', 'amount' => $post['amount'] ?? '', 'note' => $post['note'] ?? ''];
    }

    public function display(array $open, array $resolved, ?int $selectedId, array $reasons, array $decisions, string $csrf): string
    {
        return $this->render('complaints', compact('open', 'resolved', 'selectedId', 'reasons', 'decisions', 'csrf'));
    }
}
