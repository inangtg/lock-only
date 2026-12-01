// Mobile Menu Toggle
const open = document.getElementById('open-nav');
const navLinks = document.querySelector('.navbar nav ul');
const navbar = document.querySelector('.navbar');

open.addEventListener('click', (e) => {
    e.stopPropagation();
    
    // Toggle menu
    navLinks.classList.toggle('active');
    open.classList.toggle('active');
    
    // Toggle body scroll
    if (navLinks.classList.contains('active')) {
        document.body.style.overflow = 'hidden';
        document.body.style.height = '100vh';
    } else {
        document.body.style.overflow = '';
        document.body.style.height = '';
    }
});

// Close menu when clicking a link
document.querySelectorAll('.navbar nav ul li a').forEach(link => {
    link.addEventListener('click', () => {
        navLinks.classList.remove('active');
        open.classList.remove('active');
        document.body.style.overflow = '';
        document.body.style.height = '';
    });
});

// Close menu when clicking outside
document.addEventListener('click', (e) => {
    if (!e.target.closest('.navbar') && navLinks.classList.contains('active')) {
        navLinks.classList.remove('active');
        open.classList.remove('active');
        document.body.style.overflow = '';
        document.body.style.height = '';
    }
});

// Close menu on escape key
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && navLinks.classList.contains('active')) {
        navLinks.classList.remove('active');
        open.classList.remove('active');
        document.body.style.overflow = '';
        document.body.style.height = '';
    }
});

// Close menu on resize to desktop
window.addEventListener('resize', () => {
    if (window.innerWidth > 768) {
        navLinks.classList.remove('active');
        open.classList.remove('active');
        document.body.style.overflow = '';
        document.body.style.height = '';
    }
});
document.addEventListener("DOMContentLoaded", () => {
    const grid = document.querySelector(".reasons-grid");
    const indicators = document.getElementById("indicators");

    // Pastikan elements ketemu
    if (!grid || !indicators) return;

    const cards = grid.querySelectorAll(".reason-card");

    // Buat dot sesuai jumlah card
    cards.forEach((_, i) => {
        const dot = document.createElement("div");
        dot.classList.add("dot");
        if (i === 0) dot.classList.add("active");
        indicators.appendChild(dot);
    });

    const dots = indicators.querySelectorAll(".dot");

    grid.addEventListener("scroll", () => {
        let cardWidth = cards[0].offsetWidth + 20; // gap 20px di CSS
        let index = Math.round(grid.scrollLeft / cardWidth);

        dots.forEach(d => d.classList.remove("active"));
        if (dots[index]) dots[index].classList.add("active");
    });
});