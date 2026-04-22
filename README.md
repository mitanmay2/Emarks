A full-stack **Marks Management System** for engineering colleges to manage students, faculty, subjects, and academic performance efficiently.
This project combines a modern frontend with a **PHP + MySQL backend** for real-time data storage.

---

## 🚀 Features

* 🔐 Authentication System

  * Email & Password login
  * Face Recognition login (demo-based)

* 🎓 Academic Management

  * Academic years & semesters
  * Subject management

* 👨‍🎓 Student Management

  * Store PRN, email, semester details
  * Track student performance

* 👨‍🏫 **Faculty Management**

  * Assign subjects
  * Department-wise organization

* 📝 Marks Entry

  * Internal, Mid-sem, End-sem
  * Automatic grade calculation

* 📊 Reports

  * CGPA calculation
  * Performance insights

* 🗂️ Audit Logs

  * Track system activities

* ⚡ Auto Backend Setup

  * Database auto-created
  * Schema auto-loaded

---

🛠️ Tech Stack

Frontend

* HTML
* CSS
* JavaScript

Backend

* PHP (API-based)
* MySQL

Tools & Libraries

* jsPDF (Report export)
* Browser Camera API (Face login demo)

---

## 📂 Project Structure

```
EMarks/
│
├── index.html          # Main UI
├── style.css           # Styling
├── app.js              # Frontend logic
│
├── api/
│   ├── index.php       # Backend API
│   └── config.php      # DB config
│
├── database/
│   └── schema.sql      # Database schema
│
└── README.md
```

---

⚙️ Installation & Setup

1️⃣ Install Local Server

Use any:

* XAMPP
* WAMP
* Laragon

2️⃣ Move Project

```
C:\xampp\htdocs\EMarks
```

3️⃣ Configure Database

Edit `config.php`:

```php
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'emarks_db';
const DB_USER = 'root';
const DB_PASSWORD = '';
```

👉 See config file: 

---

 4️⃣ Run Project

Open in browser:

```
http://localhost/EMarks/index.html
```

---

⚡ Auto Setup (Important)

On first run:

* Database is created automatically
* Tables are generated
* Demo data is inserted

👉 Setup explained here: 

---

## 🔑 Demo Login Credentials

| Role              | Email                                                     | Password                                  |
| ----------------- | --------------------------------------------------------- | ----------------------------------------- |
| Class Coordinator | [ashwini.mam@lspgcoer.in](mailto:ashwini.mam@lspgcoer.in) | ashwini@mam                               |
| HOD               | [hod@lspgcoer.in](mailto:hod@lspgcoer.in)                 | [hod@lspgcoer.in](mailto:hod@lspgcoer.in) |
| Admin             | [Tanmay@lspgcoer.in](mailto:Tanmay@lspgcoer.in)           | Tanmay@56                                 |
| Admin             | [Amruta@lspgcoer.in](mailto:Amruta@lspgcoer.in)           | Amruta@16                                 |

---

📸 Screens / Modules

* Login System (Password + Face Login)
* Dashboard
* Academic Year Management
* Student Management
* Marks Entry System
* Reports & Analytics

---

🧠 How It Works

* Frontend sends requests via `fetch()`
* Backend (`index.php`) handles API requests 
* MySQL stores all data
* System auto-syncs frontend demo data with backend

---

⚠️ Limitations

* Face recognition is simulated
* Passwords are not hashed
* Not production-ready

---

🔐 Future Improvements

* ✅ JWT Authentication
* ✅ Real Face Recognition (AI/ML)
* ✅ Role-based access control
* ✅ Cloud deployment
* ✅ Mobile app version

---

🌟 Use Cases

* College Management System
* Student Result Portal
* Final Year Project
* Hackathon Project

---

🤝 Contributing

Feel free to fork, improve, and submit pull requests 🚀

---

📜 License

This project is for **educational purposes

---

👨‍💻 Author

Tanmay Chaudhary

