<?php

require_once "../config/database.php";

$checkin = $_POST['checkin'];
$checkout = $_POST['checkout'];
$type_id = $_POST['room_type'];

$query = "

SELECT rooms.id, rooms.room_number
FROM rooms

WHERE rooms.type_id = '$type_id'
AND rooms.id NOT IN (

SELECT room_id
FROM bookings

WHERE (
checkin_date <= '$checkout'
AND checkout_date >= '$checkin'
)

)

";

$result = mysqli_query($conn, $query);

?>

<h2>Available Rooms</h2>

<?php

if(mysqli_num_rows($result) > 0){

while($room = mysqli_fetch_assoc($result)){

?>

<div>

Room <?php echo $room['room_number']; ?>

<form action="reserve.php" method="POST">

<input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">

<input type="hidden" name="checkin" value="<?php echo $checkin; ?>">

<input type="hidden" name="checkout" value="<?php echo $checkout; ?>">

<button type="submit">Book This Room</button>

</form>

</div>

<?php
}

}else{

echo "No rooms available.";

}

?>