<?php
require_once "../config/database.php";

$query = "
SELECT rooms.room_number, rooms.status,
       room_types.name,
       room_types.description,
       room_types.price,
       room_types.max_guests,
       room_types.image
FROM rooms
JOIN room_types
ON rooms.type_id = room_types.id
";

$stmt = $pdo->query($query);
?>

<!DOCTYPE html>
<html>

<head>

<title>The Grand Haven</title>

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<link rel="stylesheet" href="../assets/css/style.css">

</head>

<body>

<!-- NAVBAR -->

<header class="navbar">
    <div class="nav-container">
        <div class="logo">The Grand Haven</div>

        <nav>
            <a href="#">Home</a>
            <a href="#about">About</a>
            <a href="#rooms">Rooms</a>
            <a href="#amenities">Amenities</a>
            <a href="#gallery">Gallery</a>
            <a href="#reservation">Reservation</a>
            <a class="login-btn" href="login.php">Login</a>
        </nav>
    </div>
</header>

<!-- HERO -->

<section class="hero">

<div class="hero-content">

<h1>Welcome to The Grand Haven</h1>

<p>Where Luxury Meets Comfort in the Heart of Paradise</p>

<a href="#reservation" class="hero-btn">Book Your Stay</a>

</div>

</section>


<!-- ABOUT -->

<section id="about" class="about fade-in">

<div class="about-container">

<div class="about-text">

<h2>Experience Unparalleled Luxury</h2>

<p>
The Grand Haven offers the perfect balance of comfort,
elegance, and modern hospitality.
</p>

<div class="stats">

<div>
<h3>150+</h3>
<p>Luxury Rooms</p>
</div>

<div>
<h3>4.9</h3>
<p>Guest Rating</p>
</div>

<div>
<h3>24/7</h3>
<p>Concierge</p>
</div>

</div>

</div>

<div class="about-image">

<img src="../assets/images/about.jpg">

</div>

</div>

</section>


<!-- ROOMS (CARD LAYOUT) -->

<section id="rooms" class="rooms fade-in">

<h2>Our Rooms & Suites</h2>

<div class="room-grid">

<?php while($room = $stmt->fetch(PDO::FETCH_ASSOC)) { ?>

<div class="room-card">

<div class="room-image">
<img src="../assets/images/<?php echo $room['image']; ?>" alt="Room Image">
</div>

<div class="room-info">

<h3><?php echo $room['name']; ?></h3>

<p class="room-desc">
<?php echo $room['description']; ?>
</p>

<p class="room-guests">
Max Guests: <?php echo $room['max_guests']; ?>
</p>

<p class="room-price">
$<?php echo $room['price']; ?> / night
</p>

<?php if(isset($_SESSION['user_id'])) { ?>
    <a href="../customer/book_room.php?room_id=<?php echo $room['id']; ?>" class="book-btn">
        Book Now
    </a>
<?php } else { ?>
    <a href="login.php" class="book-btn">
        Login to Book
    </a>
<?php } ?>
</div>

<?php } ?>

</div>

</section>


<!-- AMENITIES -->

<section id="amenities" class="amenities fade-in">

<h2>World-Class Amenities</h2>

<div class="amenities-grid">

<div class="amenity-card">Free WiFi</div>
<div class="amenity-card">Infinity Pool</div>
<div class="amenity-card">Spa & Wellness</div>
<div class="amenity-card">Fitness Center</div>
<div class="amenity-card">Restaurant & Bar</div>
<div class="amenity-card">Valet Parking</div>

</div>

</section>


<!-- GALLERY -->

<section id="gallery" class="gallery fade-in">
    <h2>Gallery</h2>

    <div class="carousel">
        <button class="carousel-btn prev">&#10094;</button>

        <div class="carousel-track">
    <img src="../assets/images/gallery1.jpg">
<img src="../assets/images/gallery2.jpg">
<img src="../assets/images/gallery3.jpg">
<img src="../assets/images/gallery4.jpg">
</div>

        <button class="carousel-btn next">&#10095;</button>
    </div>
</section>


<section id="reservation" class="reservation fade-in">

<h2>Check Room Availability</h2>

<div class="reservation-card"> <!-- ADD THIS -->

<form action="../helpers/availability.php" method="POST">

<div class="date-group">
    <input type="date" name="checkin" required>
    <i class="fa fa-calendar date-icon"></i>
</div>

<div class="date-group">
    <input type="date" name="checkout" required>
    <i class="fa fa-calendar date-icon"></i>
</div>

<select name="room_type">

<?php
$type_query = "SELECT id, name FROM room_types";
$type_stmt = $pdo->query($type_query);

while($type = $type_stmt->fetch(PDO::FETCH_ASSOC)){
?>

<option value="<?php echo $type['id']; ?>">
<?php echo $type['name']; ?>
</option>

<?php } ?>

</select>

<input type="text" name="name" placeholder="Full Name" required>

<input type="email" name="email" placeholder="Email" required>

<button type="submit">Check Availability</button>

</form>

</div> <!-- END WRAPPER -->

</section>


<!-- FOOTER -->

<footer class="footer">

<p>© 2025 The Grand Haven Hotel</p>

</footer>

<script>
const track = document.querySelector('.carousel-track');
const images = document.querySelectorAll('.carousel-track img');
const nextBtn = document.querySelector('.next');
const prevBtn = document.querySelector('.prev');

let index = 0;

function updateCarousel() {
    track.style.transform = `translateX(-${index * 100}%)`;
}

nextBtn.addEventListener('click', () => {
    index++;
    if (index >= images.length) index = 0;
    updateCarousel();
});

prevBtn.addEventListener('click', () => {
    index--;
    if (index < 0) index = images.length - 1;
    updateCarousel();
});
setInterval(() => {
    index++;
    if (index >= images.length) index = 0;
    updateCarousel();
}, 4000);

const faders = document.querySelectorAll('.fade-in');
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.classList.add('show');
        }
    });
});
faders.forEach(el => observer.observe(el));
</script>


</body>

</html>