<div id="vt-chatbot-root" style="position: fixed; right: 20px; bottom: 20px; z-index: 1080;">
    <button
        type="button"
        id="vt-chatbot-toggle"
        class="btn btn-primary rounded-circle shadow-lg d-flex align-items-center justify-content-center"
        style="width: 58px; height: 58px;"
        aria-label="Mở trợ lý AI"
        title="Trợ lý AI Việt Thịnh"
    >
        <i class="bi bi-chat-dots-fill fs-3"></i>
    </button>

    <div
        id="vt-chatbot-box"
        class="card shadow-lg border-0 d-none"
        style="width: 360px; max-width: calc(100vw - 32px); height: 500px; max-height: calc(100vh - 100px); position: absolute; right: 0; bottom: 0; border-radius: 16px; overflow: hidden;"
    >
        <div class="card-header bg-primary text-white d-flex align-items-center justify-content-between py-2 px-3">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-chat-dots-fill fs-5"></i>
                <div class="fw-semibold small lh-sm">Trợ lý AI Việt Thịnh</div>
            </div>
            <button type="button" id="vt-chatbot-close" class="btn btn-sm text-white p-1" title="Đóng">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div id="vt-chatbot-messages" class="card-body bg-light overflow-auto d-flex flex-column gap-2 p-3" style="flex: 1;">
            <div class="align-self-start bg-white border rounded-3 px-3 py-2 small shadow-sm" style="max-width: 85%;">
                Xin chào! Tôi có thể giúp bạn tìm bất kỳ sản phẩm văn phòng phẩm nào và tạo đơn thanh toán qua <strong>VNPay</strong>. Bạn đang cần tìm gì ạ?
            </div>
        </div>

        <form id="vt-chatbot-form" class="card-footer bg-white border-top p-2 d-flex gap-2">
            <input
                type="text"
                id="vt-chatbot-input"
                class="form-control form-control-sm"
                placeholder="Nhập tên sản phẩm hoặc yêu cầu..."
                autocomplete="off"
                required
            >
            <button type="submit" id="vt-chatbot-send" class="btn btn-primary btn-sm px-3">
                <i class="bi bi-send-fill"></i>
            </button>
        </form>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('vt-chatbot-toggle');
    const closeBtn = document.getElementById('vt-chatbot-close');
    const box = document.getElementById('vt-chatbot-box');
    const form = document.getElementById('vt-chatbot-form');
    const input = document.getElementById('vt-chatbot-input');
    const sendBtn = document.getElementById('vt-chatbot-send');
    const messages = document.getElementById('vt-chatbot-messages');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const appendMessage = (text, role, paymentUrl = null, orderCode = null) => {
        const wrapper = document.createElement('div');
        wrapper.className = role === 'user'
            ? 'align-self-end bg-primary text-white rounded-3 px-3 py-2 small shadow-sm'
            : 'align-self-start bg-white border rounded-3 px-3 py-2 small shadow-sm';
        wrapper.style.maxWidth = '85%';
        wrapper.style.whiteSpace = 'pre-wrap';
        wrapper.textContent = text;

        if (paymentUrl) {
            const actionWrap = document.createElement('div');
            actionWrap.className = 'mt-2 pt-2 border-top';
            const link = document.createElement('a');
            link.href = paymentUrl;
            link.className = 'btn btn-danger btn-sm w-100 fw-semibold';
            link.innerHTML = `<i class="bi bi-credit-card me-1"></i> Thanh toán VNPay${orderCode ? ' (' + orderCode + ')' : ''}`;
            actionWrap.appendChild(link);
            wrapper.appendChild(actionWrap);
        }

        messages.appendChild(wrapper);
        messages.scrollTop = messages.scrollHeight;
        return wrapper;
    };

    toggleBtn?.addEventListener('click', () => {
        box.classList.remove('d-none');
        toggleBtn.classList.add('d-none');
        input.focus();
    });

    closeBtn?.addEventListener('click', () => {
        box.classList.add('d-none');
        toggleBtn.classList.remove('d-none');
    });

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;

        appendMessage(text, 'user');
        input.value = '';
        input.disabled = true;
        sendBtn.disabled = true;

        const loadingEl = appendMessage('Đang xử lý...', 'bot');

        try {
            const res = await fetch('{{ route('chatbot.message') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ message: text }),
            });
            const data = await res.json();
            loadingEl.remove();
            appendMessage(
                data.reply || 'Không nhận được phản hồi từ máy chủ.',
                'bot',
                data.payment_url || null,
                data.order_code || null,
            );
        } catch (err) {
            loadingEl.remove();
            appendMessage('Có lỗi kết nối, vui lòng thử lại sau.', 'bot');
        } finally {
            input.disabled = false;
            sendBtn.disabled = false;
            input.focus();
        }
    });
});
</script>
@endpush
