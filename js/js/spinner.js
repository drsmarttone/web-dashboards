function showSpinner(targetSelector, bannerText = '', overlay = false) {
    const target = document.querySelector(targetSelector);
    if (!target) return;

    const wrapper = document.createElement('div');
    if (overlay) {
        wrapper.style.position = 'fixed';
        wrapper.style.top = 0;
        wrapper.style.left = 0;
        wrapper.style.width = '100%';
        wrapper.style.height = '100%';
        wrapper.style.background = 'rgba(0,0,0,0.6)';
        wrapper.style.display = 'flex';
        wrapper.style.alignItems = 'center';
        wrapper.style.justifyContent = 'center';
        wrapper.style.zIndex = 9999;
    } else {
        wrapper.style.display = 'flex';
        wrapper.style.flexDirection = 'column';
        wrapper.style.alignItems = 'center';
        wrapper.style.justifyContent = 'center';
    }

    wrapper.innerHTML = `
        <div class="spinner-box">
            <div class="notice">${bannerText}</div>
            <span class="loader"></span>
        </div>
    `;

    target.appendChild(wrapper);
}