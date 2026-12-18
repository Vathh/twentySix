export function shuffleList(list) {
    const arr = [...list];
    for (let i = arr.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [arr[i], arr[j]] = [arr[j], arr[i]];
    }
    return arr;
}

export function moveItem(list, from, to) {
    if (
        from === to
        || from < 0
        || to < 0
        || from >= list.length
        || to >= list.length
    ) {
        return [...list];
    }
    const copy = [...list];
    const [item] = copy.splice(from, 1);
    copy.splice(to, 0, item);
    return copy;
}

export function playerOrderControls() {
    return {
        dragFrom: null,
        dragOver: null,
        orderDragCleanup: null,

        startHtmlDrag(index, event) {
            this.finishOrderDrag(false);
            this.dragFrom = index;
            this.dragOver = index;
            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(index));
            }
        },

        dropHtmlDrag(index) {
            if (this.dragFrom != null && this.dragFrom !== index) {
                this.reorderPlayers(this.dragFrom, index);
            }
            this.dragFrom = null;
            this.dragOver = null;
        },

        startOrderDrag(index, event) {
            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }
            if (event.pointerType === 'mouse') {
                return;
            }
            this.finishOrderDrag(false);
            this.dragFrom = index;
            this.dragOver = index;

            const move = (nextEvent) => this.trackOrderDrag(nextEvent);
            const up = () => this.finishOrderDrag(true);
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
            window.addEventListener('pointercancel', up);
            this.orderDragCleanup = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                window.removeEventListener('pointercancel', up);
            };
            event.preventDefault();
        },

        trackOrderDrag(event) {
            if (this.dragFrom == null) {
                return;
            }
            const target = document.elementFromPoint(event.clientX, event.clientY);
            const row = target?.closest?.('[data-order-index]');
            if (!row) {
                return;
            }
            const index = Number(row.dataset.orderIndex);
            if (!Number.isNaN(index)) {
                this.dragOver = index;
            }
        },

        finishOrderDrag(commit = true) {
            this.orderDragCleanup?.();
            this.orderDragCleanup = null;
            if (
                commit
                && this.dragFrom != null
                && this.dragOver != null
                && this.dragFrom !== this.dragOver
            ) {
                this.reorderPlayers(this.dragFrom, this.dragOver);
            }
            this.dragFrom = null;
            this.dragOver = null;
        },
    };
}
