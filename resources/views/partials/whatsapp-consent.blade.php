<label class="whatsapp-consent">
    <input type="checkbox" name="whatsapp_consent" value="1" @checked(old('whatsapp_consent'))>
    <span>{{ ($admin ?? false)
        ? 'The customer agreed to receive booking updates from The Oak on WhatsApp at this number.'
        : 'I agree to receive enquiry and booking updates from The Oak on WhatsApp at this number.' }} Reply STOP to opt out.</span>
</label>
