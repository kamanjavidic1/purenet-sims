<?php
// Start the session only if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once 'db_connect.php';

$message = '';
$message_type = '';
$default_role = 'admin'; // Default selected role for the toggle

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = htmlspecialchars(trim($_POST['username']));
    $password = htmlspecialchars(trim($_POST['password']));
    $intended_role = htmlspecialchars(trim($_POST['intended_role'] ?? $default_role)); // Get intended role from form, default to admin

    if (empty($username) || empty($password)) {
        $message = 'Please enter both username and password.';
        $message_type = 'danger';
    } else {
        try {
            // Modify the query to include the intended role for stricter validation
            $stmt = $pdo->prepare("SELECT user_id, username, password_hash, role FROM users WHERE username = ? AND role = ?");
            $stmt->execute([$username, $intended_role]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Re-enabling password hashing for security.
            // If you want to bypass hashing for testing, change `password_verify($password, $user['password_hash'])` to `$password === $user['password_hash']`
            // But remember to change it back for production!
            if ($user && password_verify($password, $user['password_hash'])) {
                // Password is correct and role matches intended role, set session variables
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                // Redirect based on actual role from DB (which now matches intended_role)
                if ($user['role'] === 'admin') {
                    header('Location: admin/admin_dashboard.php');
                    exit();
                } elseif ($user['role'] === 'technician') {
                    header('Location: tech/tech_dashboard.php');
                    exit();
                } elseif ($user['role'] === 'customercare') {
                    header('Location: custcare/custcare_dashboard.php'); // Redirect to customer care dashboard
                    exit();
                }
            } else {
                $message = 'Invalid username, password, or role selection.';
                $message_type = 'danger';
            }
        } catch (PDOException $e) {
            $message = "Database error: " . $e->getMessage();
            $message_type = 'danger';
        } catch (Exception $e) {
            $message = "Application error: " . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// If already logged in, redirect to appropriate dashboard
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin/admin_dashboard.php');
        exit();
    } elseif ($_SESSION['role'] === 'technician') {
        header('Location: tech/tech_dashboard.php');
        exit();
    } elseif ($_SESSION['role'] === 'customercare') {
        header('Location: custcare/custcare_dashboard.php');
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PURENET INVENTORY MANAGEMENT SYSTEM.</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        body {
            font-family: "Inter", sans-serif;
            background: linear-gradient(135deg, #e0f2f7 0%, #c2e0f0 100%); /* Vibrant, soft gradient */
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            color: #333;
        }
        .login-container {
            max-width: 450px;
            padding: 40px;
            background-color: #ffffff;
            border-radius: 20px; /* More pronounced rounded corners */
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15); /* Stronger, softer shadow */
            text-align: center;
            border: 1px solid #e0e0e0; /* Subtle border for definition */
        }
        .login-container h2 {
            color: #004085; /* Deep blue for headings */
            margin-bottom: 35px;
            font-weight: 800; /* Extra bold heading */
            font-size: 2.2em;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .form-control {
            border-radius: 10px; /* More rounded inputs */
            padding: 12px 15px; /* More padding */
            border: 1px solid #cce0f0; /* Softer border */
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.05);
        }
        .form-control:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.3rem rgba(0, 123, 255, 0.25);
        }
        .btn-primary {
            background: linear-gradient(45deg, #007bff, #0056b3); /* Vibrant blue gradient */
            border: none;
            border-radius: 10px; /* More rounded buttons */
            padding: 14px 28px; /* Larger padding */
            font-weight: 700; /* Bolder font */
            font-size: 1.2em;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1); /* Clearer button shadow */
        }
        .btn-primary:hover {
            background: linear-gradient(45deg, #0056b3, #004085); /* Darker hover gradient */
            transform: translateY(-2px) scale(1.02); /* Lift and slightly enlarge */
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
        }
        .alert {
            border-radius: 12px;
            padding: 18px 25px;
            font-size: 1.1em;
            margin-top: 25px;
            margin-bottom: 25px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-left: 5px solid; /* Accent border */
        }
        .alert-danger { border-color: #dc3545; background-color: #f8d7da; color: #721c24; }

        .role-toggle {
            display: flex;
            justify-content: center;
            margin-bottom: 30px;
            background-color: #e9ecef; /* Light gray base */
            border-radius: 12px; /* More rounded */
            padding: 6px;
            box-shadow: inset 0 1px 5px rgba(0,0,0,0.08); /* Inner shadow */
        }
        .role-toggle .btn {
            flex-grow: 1;
            border-radius: 10px; /* Match container rounding */
            padding: 12px 18px;
            font-weight: 600;
            color: #6c757d;
            background-color: transparent;
            border: none;
            transition: all 0.3s ease;
        }
        .role-toggle .btn.active {
            background: linear-gradient(45deg, #007bff, #0056b3); /* Vibrant blue gradient for active */
            color: white;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);
            transform: translateY(-1px);
        }
        .role-toggle .btn:hover:not(.active) {
            background-color: #dbe2e9; /* Lighter hover for inactive */
            color: #495057;
        }
        .company-logo {
            width: 150px; /* Adjust as needed for a huge logo */
            height: auto;
            margin-bottom: 30px;
            border-radius: 15px; /* Rounded corners for the logo */
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1); /* Soft shadow for the logo */
        }
    </style>
</head>
<body>
    <div class="login-container">
        <img src="data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wCEAAkGBxITEhUTExIWFhUXFxcaGRgYGBoYHxgYFxgXGhgYGB4dHSggGhonGxUWITEhJSkrLi4uFx8zODMtNygtLisBCgoKDg0OGxAQGy0mICUvLS0tLTAtLS0tLS0tLy0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLS0tLf/AABEIAIkBbwMBEQACEQEDEQH/xAAcAAABBQEBAQAAAAAAAAAAAAAAAQQFBgcCAwj/xABPEAABAwEFAwcGCgYHCAMAAAABAgMRAAQFEiExBkFRBxMiYXGBkTJSU5Kh0RQVFyNCVHKxssEzNGJzorMINUR0gpPSFmODwsPh4vAlQ4T/xAAaAQEAAwEBAQAAAAAAAAAAAAAAAgMEBQEG/8QAPBEAAgIBAgMGBQIEBQIHAAAAAAECAxEEIRIxQRMUMlFhkQUiM3GBQtEjUqHwBhVyscE0U0NEY4Ki4eL/2gAMAwEAAhEDEQA/ANxoAoAoAoAoBCaArV87e3dZiUrtKFKGqW/nD34cge2rI1SfQg5xRUrdy0MDJmzOL61EJH5mrVp31ZB3IiF8sFtJOCyNabw4Y6zBGVTWl+5B3is8sVrB6dlaI6sYPtJo9N9wrybsHLJZyYes7jZ3lJCvcarenfRk1cupbrm21sFpIDVpRiP0FnAruConuqqVco80TVkXyZYBUCYUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUBSds+UizWIltHz74+gk5JP7at3YJNXV0SnuVysUTJr92kvG2yX3i20dG2+imDigZZq0zxE9lb69MkZZ3NkZZrA0mCQD0hmZIjjqBxHdWlVRRQ5sepbw5EDKRoIIBgHtzOY4VJYPGeiMog/RMTn0SAACe8eNekT0UITmkxAymImFdE6jUb99RygK62CSFAKKgmcQGZMkZ92tGl1PMsaWm5kaJBSqdJ4GDr2E61B1RfIKxrmSly7V3jYVQFl1oaoX0hHUfKR3GO2stmnXl+TTXe/P8GsbI7eWW3QgHm3ozbVv+wdFD29VYZ1OJshapFrqssCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgCgEJjM0Bj/KByjLdKrNYVEI0cfTMncQ3Gif2hmZy410KNL+qRmsu6IztuzhBJ8oiVYs88xnn1610IxUUZW2x2UAHIEdImQMScs9w0IMV70IitxiGgmOGGcJB+/2mmCJ6IGQgHQiIkGcoy0zz8aNpLL5BJt7E3YdnnV+UQjKQDvQVScgequFqv8AEGkpeI5k/Tl7s6dPwm+xfN8v3/Ye/wCzI058pJAjE2IyIjMq6wK5r/xU+lO3+r/8mn/I/wD1P/j/APZ4v7POAE+VGSgMjkAEKHHx31t0/wDiPTWPE04+vNe6M93we6KzFp/0IxSFBRBlLgjoqymRmBI3x7a78bIzjxQeV6cjjyhKLxJYZ0mDn0hMRrkvMlPWCM6lkiMrZdQIK2pCws5A55GMt4I41TOtPkWwsa5l+5P+URRUmy21XSkJQ6rKTphc6/2vGudbTjdG+q7OzNTrMaQoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoDJeVXbIqUqw2dcDMPLmP8Ahg/f4ca6Ok0/65fgzXWfpRnLbKQOjOSTiBy6QIAg9s10DMLuGcg6SRPAg7+/qr0gz2cIOJQJ8qY3hRnHH8JrxBisKgjfnkNDAzntyV7K9ZAn9nrZZ2kKUskrg4ThKpbGQSMst+tfN/GtHrdVONdPg67439fM7Hw7UaaiLlZ4vt09CUbU++JKiy2oFUDywkwM+AGIeBrkyfw/QfKo9rYubfhT/v7m5d61O7fBHp5v9hTczcEF1alyJGIdInCdNJ0qa+N6vGY0x4f9Lx7kf8upzvZLP+o7NntDB+bc51ICRC9TOIjPfVUdT8P1vy6iHZyf6o8s+q/f3JOrV6feqXGvJ8/wxvetqZfaAGTgUcsJ6IEjXcIBGVdP4V8O1uj1PDnNT5vOz8sLozFr9ZptRRnlPy6rz/BCNycQJjpE67wOvs9tfTnBHATiIOUhJKkkb53EftKrwDO3WAOoBHl/RkiToSkzrmcjUJw4kThPhZfOS7bFS4sVpV84J5pStVAfQJ3qA04gVzLqsbo6NNudmaZWY0hQATQHHPJ84eIoADqfOHiKA7oBFKA1MUAiXAdCD30B1QHKnANSB30AoUNZoDnnk+cPEUAB1PnDxFAd0AhNAc88nzh4igDnk+cPEUAB1PEeNAKpwDUgdpoBQZ0oBaA4LqfOHjQHRUBmTlQHPPJ84eIoA55PnDxFAHOp84eNAHPJ84eIoA55PnDxFAHOp84eIoDpKgdKAWgKxyhbR/ArKVJPzrnQb6idVdwz7YrTpae1nh8kV2z4YmB5TmQpSjKpgmZMyeuda7PoYTuAUg6KBMjLMDQjdPVxr3c8Yp8QBKZiRkPaDTBE9cIk6EAjTonXrOoz415ueM9WmiSMQ1IGLUwZBMDjl4V5k8FQFJ8oQoCQRII1hUHVJrx7rAWzyWiyWp62EtzzQw9IpmScXkzu0Pca+S1Gj0vwiHbcPHJv5eLkup3qtRdr5cGeFLnjmz3N32QEJUOmTBIcJIVAkHhnp2VmXxL4vOPbRj8v+lYx/uXPR6CMuzk/m++5xai5ZQClQcRJISvKRgIEGDx8U1dp4af4ypKcOCyPNrk0yq6dvw9pxlxQfR9CBtD6VLK1DCVQpJGnEpPD/ua+spqVNca1ySSz9j562bsm5vm2IlxOWQM69uLXhpVvMqHbTcp6JAUFHIkZp3HqrzcbDj4MrLoEpGY0MZSeyCK8yj1oir1YIw2hs4XEYSqMiFCII7Mj2GqbYZWSyqeHg2vYq/xbbKh36Y6Lg4LGvcde+uTZHheDrVz4o5J6oExhfwmzPD/dr/CanX40RlyZ802y7nPhKGGVOKU5GFOMzJnLXqrp2KC3Mqyyy2bYC8BmpD47FifvqPFQ/wBRBq3yHtmvW8bsUF88t5mYWhyThJOhmSk6Qob8o412VRYhbJMvW2trbtl1pdQSEOFsiDBGeYMbwcu6qdNHFuGaZyzDKKRyLpUm8n2ytSglpQEkn6aanqUktjyp7m4ViLzLeVSwhbi3MSkqQ0CIMTE5Gt+nSdZg1DasJzk2UTdCZJP6xr+8crPb9T2NNP0/cw+3WFz4Q2y0pxRcw4U4jqTEDPqroWKKeShZexZLNyf3jkVIfHYsT3Z1Diof6iLVvkPmLbeV2nnA+pxpJAW06SYkxBBmPojEk6nSq7KoPkIWyTNPtN6t2y7HHkSEuMqkb0mIUkxvBmstceG1J+Zr4uKGUYEq6nl2tNmYU4pSwCBj6iSMzwBrfPgi8szrifIszXJzeO9Ln+YPfUeOjzION3kS1x7D29q02dwpWUJcSVysGADrrnVVs6sfKz2uFufmQ+5YrBzryDjUkpYJBSSNFLOdS0kVKDXqXXPDIrkm23Uw4LDalHm1H5taj5CjnhJP0VbuBPXVeop69RXZ0NtrGaDB+UCxYFuvJWoEurBTiMGSoyPCuoorhT+xy5yacl9zTNtmgu61JM5pa0MHykVj031V+TfZ4DC7Fcdoeta7MwpxakjF5cdGEnef2hWyXBF78ijEnyLM3yc3hvS5/mD315x0eZBxu8iSu3YS2oWoqS4UFpxJGMTKkkADOoSnVlYZ7CNmd0QS+T28MZwtPhM5SsHLxq3io/mJNWeRH7Q3KqypSeedKiopUkq0IE7q8aiQyyasWwlvUkKwPCRI6Q3jLfUeKnHMi43Z5Gq8nV3vMWFDb6SlwKckEyYK1EZ9hFYbWnLY2UpqOGWaqy0wrlHvb4TblDFDbPQRvzHlGOtWXcK7ekr4K15sw3S4pC8jezNltibSq0N4yhaAkyRGIKJ0NYrrZwfysvhBSW5pPydXb6D+JXvqrvl3mS7CHkHyd3d6D+JXvp3y3zPOwh5C/J5d3oP4le+nfLfMdhX5Hmvk4u86NrSeIcV+ZipLW3ef9CL01YwtXJyADzL6vsuAKB7wB9xqyOtz4l7EHpfJlWvLZtxgkKQW1HFC0norkQRO7/3Kr+Ou5YaTXkyrhnW8rZ+g1+CMJZWlyA9qklRBUrLTMSnMZ+6uVfb8QfxCKrT7Pb7Y659f7RtrhpFpXx449/vnpgrKbS884hizpU6qMKQM4zJy4AcTkK60pV1NuCSzzf8AfM56jOxJSbeORouzvJRkF214qV6NswB1FWp7orJPVvoaY6VdS6WXY6wtiBZkdplR9tUvUWPqWqitdBwvZuxn+zt9wj7qLUWr9TDorf6UMLTsawc2yps9RkeB/IirY6ua8W5VLSQfLYrV87LqRi5xIIUI5xI/EOPb41prvjLZexktolHd+5DbAPqsN4mzLPzT4hJOhIkoPbqk1RqIZWUX6eeHh9TYqxG4Y35+rvfu1/canX40RlyZgl0f1zY/tN/81dDUeFmaHNH0TXMNZl/KPeTJW+2lSSQ1C4I8qMh9rya6NEH2WWc++S7TCGt0pIuJM+nMdmMxUK/r/guj9Ii+R2fjW0zrza/xppq+RKnmbdWE0Gc8pAzej0B+410NN9P3Ofqfqew/5M/6oT/+j+Y5Wa36nsaaPp+5lFkT/wDK2IzqtvLsUa3ajwsrr5n0dXKNZm3KNeTPOLbkEhlQcjrBgHriPEV0dNB9m2+Rg1Ml2mEeOwCVfEtonQl3D4CfbVD+si+v6bM/sl7Jsd6tWlxKihCQSExJlCk5T1mtN0HJNEIyw8mjp5YrGf8A6LR6qf8AVWTu0i3t4k9sntyxb3VNNNuJKUYjjAGUgbic86rnU4cyULVJ7FY5XF4Vzwszh/mVt0jxBv1KruZnth2fXa7P8IUAkqKkoUNCpEAhY3TP/ulXOant1RTwtfY0vks2zU6PgNqMPtdFBUc3AnLCeKxHeM6wXVYeUaarM7MrXKMeg7+/V/zVtXgX4ME/E/yaJtf/AFafstfeisWm+qjo2eAyHZzaFuwXo6+4haklGEBAEypKM8yOBrTfByWCmElHc0BPLDYz/wDRaPVT/qrN3aRY74ll2R2vZt/Oc0haebiccfSnSCeFVTrcOZOFilyLFUCZ8/8AKSfnD+/X+ddReCJgfiZvF3/om/sJ/CK5j5m5chxXh6ML+tvM2d53zG1EdsZDxip1R4pqJGTwmz5ztjgmF/S6WIaznu6675gL9/R98i2fbb/CquPqeaNlRrtZS0r20W2lisS0t2lxSFKGIQhaspjVII3VZGqUllEXNLZkUOVa6vrCv8p3/TUuwmR7WJIXdt/drxARakAnQLBQT6wFRdU10PVZF9SypUCJBkHeKrJnnabOlxJStIUk6g16pNPKPGk1hmS8pd0mztKCQTJTzZ39JQSU9sGO8V0areKLZisr4ZYLhyc7IIsNnClJBtDgBcVwnMIHUPaaxW2cT9DVXDhRbzVRYVi9dv7us6ihdoBUNQhKlweBwggVZGqb6Fbtiuo1snKbdizHPKR9ttaR4xFeumaPFdBlrstqQ4kLbWlaToUkEeyq2sFieTxve2oZZW4vMJGnEnIDvNTqg5yUUQtmoQcmYdtXa1lTL4GFSFSCN2eJIHDNJ8a6dtaSOVVY2zdbutYdabdGi0pV4ia5LWHg7CeVk8b8/V3v3a/uNSr8aPJcmfN19858KaLSl85hTgwA4gZPkxmTXVsS6mRZ6Ey3Zr3WIU5bCCNIcFV9lUt8oi52eTJS4+Tm2vqCXAWWZlSlmVK00TvPbA7artvjFYi8iumTeWsGj7WXWlq7gy0mENc3A6gYk9eczVGnl/FyzVOOIYRnHJk+li+nW1mOdQoIJ3k4Vgd4CvCrtSsxyQq2ZuVYDQZTylXogrfSlWYbCD9o6jwNdKiLjTk518lK3BZeTxgouhsHeh1Q7FqWoew1jsebDXSsVmI34FfCGeaK+ehOHDrMnCUxvmulbjG5RHPQsFmsN7qHztptTad5VjjPvqrsqujR45z6pjS49nHLRbDYi8EfSUpRkrAhRKfOJBmD215ZZwR25EYV8Uja7fdrdmu5bDQhCGlAcTlmTxJMk9tY623Ym/M2tKMMIxO7LtRar2Zs7pVgUnPCcJEIUrI9orddNxy10M8YqWzNYRyaWEaF71/+1Z+/W+hJ6StkncGx9msjqnmseNScJxKkRIOka5CqLbpWeIsrpjXyKbyweUr+6ufc5WvS/Tf3IW+JDrkcsiHbpKFiUl53uzEEddZ7ZONmUTgk44ZAbYbKupdSto4X0EFC5jGkeTnuUPeDurVGSsjkyzTgyt31bHHLOvnj87zpUoDTOZ0yGZq5rEEjM3mTZsW1/wDVp+y196K5+m+qjqWeAybZK42rberrTxXgCMQwqgylKOrTM1quslXuiiEFPZmoI5NrENC96/8A2qnv1voevSVsl9nNl7PYi4WcfzhBViVOk6ZZa1nssc3ll1dagsIm6rLD5/5Sf0h/fr/Oup+iJgfiZvF3/om/sJ/CK5j5m5chxXh6VXlJeIsSkj6a0J7pn8q1aRfxCq7wmHWp6VAKEpSoxoCMWUdxrsJGNl//AKP3kWz943+FVcfU80bKuprlZS0yvlaYSt4BSQr5nKQMjJzE6V0tH4Mepmu5mZNWNsgwlMyRBy8mCOwnMVtcI+Rkcn5jj4qbXBSIEZkZ4TJ1BOeQ++ouuJB2SLfyZbSu2a0JsjqiplwwmT5Cj5JTOgOhTxPjz9RV16mui3fHQ2qsRsI++bpRaA2F/QcQ5pM4DMewVOM3HPqRlHOCQqBIp/KXbHEsJZbJSXSoKIyOBIEgduId01s0dcZSbl0MmrnKMUo9TIEXe2nEAnEd0pzzjrjfrXSUIo57nJjo3eyspSpAAjCFJhB4gkDU6514644CseTzul612NZXZXFZKhSNx4YkzBHWKzzoyi+F/CT9s2otltIQ6hLaEZ4RliUN+Zz3gdtNPT2byeai7tFgir3RiZUoDIjPikpVkD41fZvFmaG0katyZ2nnLuZzzSFJ9VR/KK49qxNnZpeYInL6E2d0f7tX3GvK/GiyXIwe52VfHFkUEqwhaAThMAjFOfDOujqF8mTLX4j6FrlmsKA8rVZ0uIUhQlKgQew16m08o8ayYvtzsa4hYX0wUeQ8gE5AyAqMwRnvETXSrnG1c9zJYnAhztTevN82baqNJA6UfawzUnpEt9ivvD5DnZrY+121aUqSptgKBW4sEFWs4ZzKiJ6s5zqu65RWBVS5PJuK7OlDBbQISlspSOACYFYE/mN+MIwGyWdXxpYyEqIDjYJwmAQqdY666eo8GTLX4j6FfZStJSoSCII7a5abTyjU1lYZj23NxusPIdZxB5sgoUAekgEkd4JPia6MMWxyYJ5rlgvNlvv4bdrjmEpc5tSXEEHorAz13HUdtZIx4LUjWp8UMmLWs2hu1h+zlSVoAAVgORgpMZGRBNdKVKmt2jL2nCTDW1F8n+0q/wAv/wAKq7pH0PHqZeo+sm0t7BxrG+pSVOICoRuKgDPR4TVdmnjFZENRKTwT3K+g4sgTNnUkQCc1FYH300m8GjRdsyT5Emym7QFAg887kQRvHGsuo8ZZX4S33xdqX0YTkoZpVwPuqNdjg8ntkFNYMe26sCghQ5tXOSMUCZiROme6umnmGU9jlyWJYa3NK2rQTdxH7LX3prBp/qo6dngMQTaLUza12iyqWhShhkoOkJB3HLog10Z0KXNoydo48iZa2nvk/wBpV6n/AIVV3SPoePUy9Sb2Z2gvM2yzoeeUpta4V0IEQcicIiqbqIwjklVfKckjYawm4wTlHs6i6oBKiQ8pRhJORyrqJZrTMEvE0bnd/wCib+wn7hXMfM3LkOK8PSm8p36BocXR+FVbNH439im7kYk5kokplJUsdRiYz4zNdZPkZGaH/R98i2fbb/CquPqeaNlXU1yspaZdyqE89kYPMmD1yqulo/D+TNfzM2zBV0fphWIZRkARB1GcxW/GNzHIkrErpeHHNKiSQQc+PjTBVI83EYXLNhEEODCQdfnARl1HLurLesIsqeWfRlcg6wUAUBBbWXYp1CVJGJTcmOIMTHX0RWjT2KLw+pRfW5LK6GU226yPIk4cUJJIUmTMDjHCurGXmcyUfI8MCkkBSNR2dKYGe7KKnnJDGASRAMmZSZzBSUgJAPEE1HAbPdUjECknQgjdHlanjOVCLObUAW1ZicCyCJEhXSIUDnOleNbNnie6RfuR4/8Ax/8AxXPyrkX+I7On8BdHnAlJUZgcASe4DM1SXjFu+LOZ6YEGOkkoz6sQE91e4Z5lDpFsbOjiT/iFMMZRx8ZMemb9dPvphnuQ+MmPTN+un30wxkT4yY9M366ffTDB5/CbLM42Z4yivfmPNj1+MmPTN+un315hjIfGTHpm/XT76YYyJ8YMela9ZPvphjKF+MmfTN+un30wxkQ3ix6Vv10++mGNg+MGPSt+un30wxlB8PY9K36yffTDGUHw9j0rfrJ99MMZQfD2PSt+sn30wxlAbwY9K36yffTDGUKLwY9K366ffTDGUHxiz6Vv10++mGMoDb2PSt+sn30wxlB8YM+lb9ZPvphjKE+HMekb9ZPvphjKF+HMekb9ZPvphjKGdv2isjKca3kRMdEhRnM6Jk7jXqjJnmUUzbblSFmPN2VoOr+kteIJSZIiMioyDwFX16ZyXE+RXO1LZFbsXKTb1kFSmJICsHNHySopHSxayNKk6YkO0kT1n5V1BpC3bEtIUny8QwqIJSopgGBiByNR7u+jJu5LmX7Z+9k2qztvpBSFjQ7joRVEo8LwWRlxLJC8ozc2dB81xPtBFaNI/n/BC3kYbagUqWDHRWeiZUOkozHA5V11yRjZoH9H3yLZ9tv8Kq5Gp5o2VdTXaylpmHKkjE9HFk/equlo/D+TNfzMzZIVIJwqJIM8dQDv8pJzrezGx8HowrMAgCQcpIOZT4eIrxvBVJZJbYC61W22trwkMsEKUTxBlKftFUGOArn6m3Y1aerc3euedAhtrrepmyuOIPTEFPcQSPAGsusv7GvPVtIuor45YHdzXmi0soebMhQ8DvSesGr65qcVJFcouLwx9UyJHXncbD/6RsYvOGR8Rr31bC6cOTK50wnzRW7fsOYPNOhQ8xwSPED8q1Q1i/UvYyy0j/S/crdu2dU2RzjakDLMElJjQa1qhdGXhZlnS4+JEa7YinJZkKyC8zroCd2aRuqxNMpaaGNtWeZUo5KCFYh+1kCR1Uk3ws8STkkaLyRtFN3Jn6Tjh7pj8q5F/jOzp18hclpkRVJcRBuFKiSrCZ4AiP4qr4G+pL5P5TzXsnZVGVNIOUeSmfGJooPqzz5fL/kh3OSu6yZLBk/tH8q1w1E4rCKnXFnPyUXV6A+ual3qz09kOyiHyU3V6A+uad6s9PZHnZRF+Sq6vQH1zTvVnp7IdjEPkqur0B9Y071Z6eyHYxF+Su6/QH1jTvVnp7IdjEPksuv0B9Y071Z6eyPOwj/bF+S26/q59Y071Z6eyHYQ/th8l11/V/4jXnep+nsOwh/bF+S+6/q/8Rp3qfp7DsIf2xfkwuv6v/Ead6n6ex53eH9sX5Mbs+r/AMRp3qfp7Du8P7YfJldn1f8AiNO9T9PYd3h/bF+TO7Pq/tNO9T9PY87tD19xfk0uz6v7TTvU/T2Hdq/X3FHJtdv1f2mneZ+nsO7Q9fcX5OLt+rjxp3mfp7Du0PX3F+Tm7fq48ad5n6ew7tD19xfk7u76uPGneZ+nsO7Q9fcUcnt3fVxTvM/T2PO61+vuxjauTGxYTzCebWSTiPSyIMgacaktU34kiXYJbpkHtzsc8UuFDYWlQJlAzScRUJTqRnuq+m6Mlwt4K7K2t0UmxXa8EIBbUChOGMCpJKwTnGkAe2pSg0unuVKabS3LLZNl7wXZEN/B4HNYRLiRkVFUxqDCt9RVlSTWf6Fk4TbykaTsVdjlmsbTTkBYBxAZwSSYnfWGyWZZRpgsRSZ1tjZsdkdG9IxeqZPsmp6eWLELFmJhV/NKQ9zkiD0pjOMIB7elPjXZg9jHJblz/o/HoWz943+FVcrU80aquprlZS0q+1myHw1QVz5a6OEwkEkSTrIjWtNGo7JYxkqnXxdSup5Jk/XV+oP9VaP8wf8AKUvSp9R1YuSmygguuuO9WSAe2JPgaqnrJS5IlHSxXNl3u672mGw2yhKEDRKRHf1nrrI228s0JJLCHClACSYA1JrxvB6Ua/L1FpUpKM20ggftE5T7q+U+JartrUo+Ff19TtaSns4b82U+7bdabuVzjKg6yowoZxl5w+grdNadLrXF/wDH7FV2nTX/ACaDcm3ljfgKXzSz9FwwJ6laGuzXq659cMwSplEs6FgiQQRxGdaSk6oBFJBEESDuNAVm/LgSAVtjL6SN0cR7q2U3tvEjHdQsZj7GXbYshpGGZCzKZGYzBUJ3itkpZj6mCMcS9DXdi7FzNhs6DkQ2Ce1XSP31yrHmTOxWsRSJd95KElSjCQJJqqc4wi5SeEiyMXJ4RV7PtY8/Js1iWtAMBa1c2FfZyM1kerk94QbReqEvFJIf2PaBRdQy9Z3GlrBwny0mBJGIDLIbxUqtUpy4HFp+qIzp4VxJpomnXUpBUogACSTkAOutTaSyypJvZFXTtkXVKTZLM4+E6r8hE9sGsctZ/wBuLl9i9UfzNIcf7SuNwbTZVtp3rSecCetUAEDXODpXkNb/ANyLj9w9P/K0yfs76VpC0KCkqEggyCOIrammsooaxzI+13tgtLTHNkh0KOOcgUiYPWR9x4VS7krez9Mk1X8nGSlXlYizAJryTwsnqWXgj7hvT4SyHcBQcSklJMwUKKTmOsVXRarYKa6krIcEuEkatIEXd17F119vmyksqAknywZgjhpVFd/acWFybRbOvhxnqN1XtasUCxEjjzgA/DVC1dmcdnIn2Mf50MLNtVaHFKSmwOHAcKjjTAMAxMcCKR1rlHijBs9enSeHJE1c14OvBfOWdbJSqAFEHEI1Ebq01WOay1j7lM4qL2eTjZ69/hKFqLZbKHFNkEzmkJM9nSqOmvV8ONLB7bX2cuE9r4vdmzNlx5eFO7eSeAG81Oy2NazJkYwcnhEExtPaXRiZsCyg6KWrBI4gYTWSWsn+muTReqI9ZJD6y7SJxpbfbUwtRhOOClR4BQ0PAGCatr1cJvhaafkyE6HFZW6J2tRSQd37RoXaXLKtBbWnNEkQ4kEyU9eWlZadVG2TjyaePYuspcEn5k5WopIx29cNqRZubPTbUsLnLonNMccxVHbLtey9MlnZ/Jxnte95t2dpTrhhI4ZkngBxqdtsK1mTPIQc3hEHZto7W6Atu71hB0Li8BI4gYTWV6qzpW2i1Ux6yRJ3RffPOLaU0404gSQoZEEwClQyI9tX06hW5WGmvMhZU4bktV5UcOthSSk6EEHsNep43BhW2N1qQSBONpeEx5ijqfZ412aZ5/JinHBOf0ffItn22/wqrn6nmjRV1NcrKWnk7aEJyUtKT1kD768bSPcM4+HNelR6w99ecS8xhnk9e9nR5T7Y7Vp99eOyK5s9UZPoQV57f2JqcKy6rggT7TlVE9ZVHk8lkaJsqdvv6124wRzLMThmCoAjMk66jgM64+s17mmly8v3N9GmUXljhCEpTABgYcpg5wciM56Sd8Z1yGpZ3N23Q6dGZBhUgAhQGZ6ShwmYrzc92GFvuJlw+SUqOUphJ1jMaKEAnjVkL5w2ISrjLcZN3fbLOSbM+sRnhmMhkciSnLhW2rXOPmjPPTp+pMXdyg2lhQRbGsQ84DCrt81Xsrp0/EM89/8Acx2aXHLY0e77c282l1pQUhQkEfceBrqRkpLKMbTTwxyRUjwynbC5Oet1mswHRLqyepHzaj7JFbuP+GpHP7P+I4mqpTAgaCsJ0BhftmU4wtCdSMqya6t2UuK9P6F+nmo2Jsj7lv8As+BDSlBlxACS2vowUgCEk5KHWK9o1NU44i/weWVTi90TySDBEHgdfCtJSV3a350s2WY55UGDBwpBUo+APeRXP1adtsaenNmqn5ISn15InrJZUNIS22kJSkQAN1dCMVFYRmbbeWei0AiCJBryUVJYYTaeUVy4G/g9qesqf0Sk862nzMwFgdRJB7zWTTfJOVXlyL7vmipnte365ZftK/luV5L/AKtfY9X0H9yfrcZjlzQ9hqM/Cz2PNEFsT+rn98//ADVVm0P0Il2o+oyfrWUEDcn63a+1v/qVh0fjs/1M03+GH2J41uZmK1sUok2ufrKx4JSB7Kw6Bfw392adT4l9iy1uMxXdivJtH95X/Larn/Dfo/n9jTq/qHgbGm1W9RcGJuzpBSk5grUTEjqwk/4hwqNUO21ErJco7JEpvs6lFdd2WkCukZBjfF2t2hpTbiZBHgdxB1B66o1FSsg/PoWVTcZDPZG1rcs4Dhlba1tKPHm1QDprhwz1zXmlsc6k2e3R4ZtIg3boTarTaDJQ6wWy0tJgpKi4T1ESBka51dLm5yg91L99jVOxRUU+TRYNn71LyVIcGF5swtOk8Fp/ZV7MxurpUXK2Pr1MltfA/Qa2z+sbP+6e/wCSqP8Azn/tLP8AwPyLthZlKbQtKSsNuIWpA+mlKkkp7wDUddDeFj5Re57p5bSj1Y7sG0FmdyS6kK3oV0VDqKTnWqu+uxZiymVcovDRJgDWriAtAFAUflAukEh6OisYHPyP5dwrbpbP0lFsepXeQNspFuScil1APaAoflUNTzRKrqa1WUtKbt7djT36QQUokKGo19lcH4m3G5SXkdLRpOGH5lKd2WaEdN3U5wFAQJnITXMWql5I2dijpvZhmRKlGRxEYsM6xvkRXnepN7YPexQ9s90sIhSW4MEHEAr9kHPTSe+qpXzaw2TVcUPcInsBInQtlWIwe4d1Q3wS2ycOEBOaikYUwTEDpAjPwHdXib8gzttrGJglJyVpIIgJWmJyiaks42POoi5I1OMHQmMRwaCRvj2mvEGIlc5iQToDkQspUpSDxEZ160sBM87dZUrQZQVwSCmc4xZxOcjWlcnF5TwJJNDzkdeUW7QgnohSCOoqBn8Ir6nQN4kjjalbpmi10DKRLN1g2xdpUNEBCO/Nau+EjuNWSn8iiVRh87kS1VlohNANbXdrLoIcbSqdZAzrPZpKbHmUVnz6lsLrI7JlZvSxfAXGnbOopQtxCFsz0VBRiUjQKEzkN1ZZRemsjwt4e2C5PtYvK3RIbTJ5txi04ZDS+lEyEKSpKiOyQrsSas1HyXRsfLkRq+aDh+SfbWFAKBBBAIIzBB0IrdzMwqlACTkBRvAKvcbvwi3PWhObbaA0lXFRIUqOwJHjXO0jdts7unJGq9cEIw69R1e365ZftK/luVOX/Vr7Hi+g/uT9bjMcrGR7KjJZTR6uZAbGHC260fKQ85I6lqxpPgr2Gsmgf8FLyL9Svnz5lhJraZyubLvc4/bHB5POJQDxKQSY9eO0GufoHxcc+jk8GrUrHDHyRYzXQZlKxsP/AGv+9OfcmsOg+m/uaNT4iz1uM5XdivJtH95X/Larn/Dfo/n9jTq/qCWVQYtziVABL6UlKuLiZ6JPEpIj7Br2j+HdOD67oWfPXGS6bFjreZhpetvQw0pxZAAB141RqblVW5P8erLKq3OaRF7EsKTZsagQXlrdg6gLV0Z/wgHvqGirlClKXMlqJKVjwcbPfrdt7Wf+pVOi8Vn3/wCWT1HKP2OtobtWFC1WcDn2xpMBxE9JCuIiY4HPjUr63XLtoflHlclJcEvwR1mvdD942fCCCGHFKByKSSBhI3EYT7KhXNWanjjy4f3JSi41cL8y4GuiZRhbbks7vlsoVvzSNePbWSeiok88OH6bf7F0dRYtskLZGzZLa2whalMvJWQ2ok82pABlJJyBzEaVXTxVXdlnKxknPE4ceMMtVbzMFAeNssyXEKbWJSoQa9jJxeUeNZWCl8nlyLslqvBtQyU42tJ84KCsx3zV981PDRCtYyi9VnLCubT6nKegfzr5/wCLfU/B09F4fyVZEEqUhRKSdM5SohWLLIjROVcafQ6ETpLoyzJz3ZGAJOUa9FR7xUEiTZwMgogyIMK8rojKDv8AO141NrfYiuR0FJGHd0ScvojogiOAJHgajhs9yiEuuwqvK1hsEhlPSWoZdp+0TkOoV2NDpeJ4f5MGpuxyNQRcDKEBLYwQMjJPjOtdKz4bS18mz8/3MkNXNeLdEJet1nRaYz8oCRwPYY7K4mp0s6vGvyuR0aroz8LIdxqMQKssWJJk5GABundx31gclnmaUiHvm1uKKW2EFThyMAk5knowZ8oznWrTVdpL/gptnwov2wmz5sdnwr/SLOJcZwYACe4fnX1Omp7OGHzONbPjlsWOtBUFAFANbysCHkFC5iQcjBBGhHWDVV1Ktjwt4+xOubg8kQbstyMmrWCnOA4gLI4Z5E986a1m4NXHZSi/wXcVD5poSz7OrU8h60vl0oMoRACQriYAmM4EeNe16aTs7S15a5eSPJXLh4YLCJ91sKBSoSDqK1zgprhlyKIycXlEAbgean4LaS2kmcCkhaBOsAjLuIHVWFae+raqe3k/3NPa1z8a39Dxf2etL4CbRayUfSShITOumWWR34sxIipd3us2tkseSPO1rh4Fv6lgu+wtstpbbSEoSMgPvPE9dbIQUFwrkZ5SbeWR1+XU46pDjTgbcR5KinFEgg5aHI1ku09jtVkGspY3L67YKDhJDP4tvL68j/ITTh1XnEZo8mSVyWe1Ix/CXkuyRhKUBEDfMVoqViXzsqm4/pPC8riKnOeYdLLsQVAAhQ3BYOShP5wRWezTTU+OmWH1T5MthbFx4ZrIyeua3OpwO2wBJ1wICcuzUnvjqNRlTqLFwzkkuuOZJWVQ3inn1Jy6rubs7SWmwcKd5zKicypR3knOtldca4qMeSM8pOTyx3UyJF3JdZYL0kHnHCsRulKQZ65BPfWbS0uqLi31ZbdYpvKJStJURdw3YpgOhSgcbpWI3ApQI/hrNpaXTXwstusU5ZQ5vO7m30FCxI47x1ipX6eNy35rk/I8rtcHsQxum3I6LVslO7nEBZHAYtdOM1nVerjspJ/fmW8VD3aaOU7K844HLU8p7CZSgwE6yMUAA9gAGQmalDSylLjull9F0R5K5JcMFj/cswFbTORd2XYpt590qBDuCAN2HFr61ZtPQ63Jt83kutsU0sdCUrSUkGLgi2otSSAA2tBTGfSIIz6oPjWOrSdnc5x5PoaJ3cVai+Y7ve6kvhJxKQtE4FpMFJO8eAyOWWc1ZfR2jUovDXIhXZw5TWUyPFgvAZC1oKeJbTijt0nrw1Tw6xbZj99yzNHkz2ue4S24X3XVOukYQTokZThHEwJPgAMqto0/BJzk8yfUhZbxLhSwkTdaSkKAKAKAKArW1aokickbu+uB8V+p+Dp6LwfkrTgziJ6RIg4VSIV9I6yfbXExhnRyKkSROcxmBGoIk9sgd1RTywcGYB+kE6gnIGQCQdQRXuGhzOLWgrQ4kDMoVhUOPSOE5ZHf317DZpvzPJbppHlycbQsWbFZ3k82pS55w8dMK/Njduzr6XRaiEVh9epyNRVJ7mppUCJBkHfXVMYEUayBuu72Tq0g/wCEVnejoby4L2Rar7F+p+52xZW0eQhKfsgD7qthXCCxFJfYhKcpc2e1TIhQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQEBf7RKpIIEROtcH4pXJzy1tjB0tHJKOFzKzaLJhxKCdVA6CCRMk9ZB8RXFnFrdnQi0+R5DoqA46bwAnMgndpr+1Va8yb8hERAhMAiQMhAMwkbjpuo+YXI5WqJlMmCpY3EmEwCZ4n1akt+p49hpel0tvAg5OCAlWk5JmfOGcVOq1w5ciE4KQzsNut9hyaXzrUiEwVDMTkNU5cK6mn+IOO2cejMdulz0LDYeVBGj9nUk8UGR4GCK6cNfF+Jexklpn0ZKp5RrBGalj/AAGre+1Ffd5krc20CbUZaadwekUnCn/DOau6ra7lZ4U8eZCUOHmTNXEAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoAoBFAHI140msM9TxyI21XMk5oOE+Irm3fDIS3rfC/6GuvWSW0tyHtN0OJ1bxdaT27u87q5Fvw++H6c+qN0NVXLrj7kKuxqSMJWdCOkmDvggjQiawWYg/mWPuaY78nk5wEjpEZp3ahUyCMhwHjUFKPmSwzwU8RhkgxrlG6D2g0WAeS31KybSokGUkDFEpKYMDMdI+yra65SfyrJCUkuZ7/AOzdstJ6TaW0mM1gA7tBmrd1V0qPhtz6Y+/7GS3Vw+5O3Nyf2ZohTg51Q45JH+Hf312KdDCG8t2YJ6iUtlsW1CAAAAABoBlFbTOdUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUAUA1t3kms2o8LLqeZTL01r5HU+I7lXIb3f5Xf+VXaTmV38i9Xf5I7K+rp5I4tnMd1cVhQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQBQH/2Q==" alt="Company Logo" class="company-logo">
        <h2>PURENET INVENTORY MANAGEMENT SYSTEM.</h2>
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <form method="POST" action="index.php" id="loginForm">
            <div class="role-toggle">
                <button type="button" class="btn" id="adminToggle" data-role="admin">Admin Login</button>
                <button type="button" class="btn" id="techToggle" data-role="technician">Technician Login</button>
                <button type="button" class="btn" id="custCareToggle" data-role="customercare">Front Office Login</button>
            </div>
            <input type="hidden" name="intended_role" id="intendedRole" value="<?php echo htmlspecialchars($default_role); ?>">

            <div class="mb-3">
                <input type="text" class="form-control" id="username" name="username" placeholder="Username" required>
            </div>
            <div class="mb-4">
                <input type="password" class="form-control" id="password" name="password" placeholder="Password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Login</button>
        </form>
    </div>

    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const adminToggle = document.getElementById('adminToggle');
            const techToggle = document.getElementById('techToggle');
            const custCareToggle = document.getElementById('custCareToggle'); // New toggle
            const intendedRoleInput = document.getElementById('intendedRole');

            // Function to set active toggle
            function setActiveToggle(activeToggle) {
                adminToggle.classList.remove('active');
                techToggle.classList.remove('active');
                custCareToggle.classList.remove('active'); // Remove active from new toggle
                activeToggle.classList.add('active');
                intendedRoleInput.value = activeToggle.dataset.role;
            }

            // Set initial active state based on default_role from PHP
            const initialRole = intendedRoleInput.value;
            if (initialRole === 'admin') {
                setActiveToggle(adminToggle);
            } else if (initialRole === 'technician') {
                setActiveToggle(techToggle);
            } else if (initialRole === 'customercare') { // Initialize new toggle
                setActiveToggle(custCareToggle);
            }

            adminToggle.addEventListener('click', function() {
                setActiveToggle(adminToggle);
            });

            techToggle.addEventListener('click', function() {
                setActiveToggle(techToggle);
            });

            custCareToggle.addEventListener('click', function() { // Event listener for new toggle
                setActiveToggle(custCareToggle);
            });
        });
    </script>
</body>
</html>
