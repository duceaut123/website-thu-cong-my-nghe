<?php require __DIR__ . '/bootstrap.php'; ?>
<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
<main class="contact-page">
    <h2>Liên Hệ & Đặt Hàng</h2>

    <div class="contact-content">
        <div class="contact-info-details">
            <h3>Thông tin Cửa hàng</h3>
            <p><strong>Địa chỉ:</strong> 123 Phố Đồ Thủ Công, Quận Hoàn Kiếm, Hà Nội</p>
            <p><strong>Điện thoại:</strong> 0987.654.321 (Zalo/Viber)</p>
            <p><strong>Email:</strong> order@thucongviet.com</p>
            <p>Hãy liên hệ với chúng tôi để được tư vấn về sản phẩm và đặt hàng nhanh nhất!</p>
        </div>

        <div class="contact-form-area">
            <h3>Gửi Yêu Cầu Đặt Hàng/Tư Vấn</h3>
            <form action="#" method="POST" class="contact-form">
                
                <label for="name">Họ và Tên (*)</label>
                <input type="text" id="name" name="customer_name" required>

                <label for="email">Email (*)</label>
                <input type="email" id="email" name="customer_email" required>

                <label for="phone">Điện thoại (*)</label>
                <input type="tel" id="phone" name="customer_phone" required>

                <label for="product">Sản phẩm muốn đặt (hoặc Mã SP)</label>
                <input type="text" id="product" name="product_interest">

                <label for="message">Nội dung/Yêu cầu khác</label>
                <textarea id="message" name="message_body" rows="5"></textarea>

                <button type="submit" class="btn-submit">Gửi Đơn Hàng/Yêu Cầu</button>
            </form>
        </div>
    </div>
    
    <h3>Vị Trí Cửa Hàng</h3>
    <div class="map-container">
         <iframe 
            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3724.0848972166683!2d105.79155707435166!3d21.028017587787474!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x3135ab411f173b5f%3A0xe54d6f8303866160!2zSGFub2kgVHJhZGl0aW9uYWwgQ3JhZnRz!5e0!3m2!1sen!2sVN!4v1700000000000!5m2!1sen!2sVN" 
            width="100%" 
            height="450" 
            style="border:0;" 
            allowfullscreen="" 
            loading="lazy">
        </iframe>
    </div>
</main>