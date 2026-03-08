import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { AuthProvider } from './contexts/AuthContext';
import { Layout } from './components/Layout';
import {
  Hero,
  PyriProblemsSection,
  HowPyriWorksSection,
  PyriOutcomesSection,
  CtaSection,
  Footer,
  CookieBanner,
} from './components';
import { Login } from './pages/Login';
import { Signup } from './pages/Signup';

function HomePage() {
  return (
    <>
      <main>
        <Hero />
        <PyriProblemsSection />
        <HowPyriWorksSection />
        <PyriOutcomesSection />
        <CtaSection />
        <Footer />
      </main>
      <CookieBanner />
    </>
  );
}

function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Routes>
          <Route
            path="/"
            element={
              <Layout>
                <HomePage />
              </Layout>
            }
          />
          <Route path="/login" element={<Login />} />
          <Route path="/signup" element={<Signup />} />
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  );
}

export default App;
