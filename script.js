
document.addEventListener("DOMContentLoaded", function () {
    const slideshowImage = document.querySelector(".hero-image img");

    if (!slideshowImage) {
        return;
    }

    let images = [];
    let currentIndex = 0;
    let slideshowTimer = null;

    // Load slideshow images
    async function loadHomepageSlides() {
        try {
            const response = await fetch("api/get_homepage_slides.php", {
                method: "GET",
                cache: "no-store"
            });

            if (!response.ok) {
                throw new Error("Unable to load slideshow.");
            }

            const result = await response.json();

            if (!result.success || !Array.isArray(result.slides)) {
                throw new Error("Invalid slideshow response.");
            }

            images = result.slides
                .filter(function (slide) {
                    return typeof slide.image_path === "string";
                })
                .map(function (slide) {
                    return {
                        src: slide.image_path,
                        title: slide.image_title || "Barangay community activity"
                    };
                });

            if (images.length === 0) {
                return;
            }

            slideshowImage.src = images[0].src;
            slideshowImage.alt = images[0].title;

            if (images.length > 1) {
                startSlideshow();
            }

        } catch (error) {
            console.error("Slideshow error:", error);
        }
    }

    // Change image every 5 seconds
    function startSlideshow() {
        if (slideshowTimer !== null) {
            clearInterval(slideshowTimer);
        }

        slideshowTimer = setInterval(function () {
            const nextIndex = (currentIndex + 1) % images.length;
            const nextImage = images[nextIndex];
            const preloader = new Image();

            preloader.onload = function () {
                slideshowImage.classList.add("fade-out");

                setTimeout(function () {
                    currentIndex = nextIndex;

                    slideshowImage.src = nextImage.src;
                    slideshowImage.alt = nextImage.title;

                    slideshowImage.classList.remove("fade-out");
                }, 500);
            };

            preloader.onerror = function () {
                console.warn("Could not load image:", nextImage.src);
            };

            preloader.src = nextImage.src;

        }, 5000);
    }

    loadHomepageSlides();
});
